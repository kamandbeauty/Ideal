#!/usr/bin/env python3
"""Independent PHP processes; disposable WordPress only. No production HTTP traffic."""
import argparse
import json
import os
import pathlib
import secrets
import statistics
import subprocess
import tempfile
import time

def wp(root, *args):
    return subprocess.check_output(["wp", *args, "--path="+root], text=True, timeout=60).strip()

def barrier(directory, suffix, total, workers):
    deadline = time.monotonic() + 150
    while time.monotonic() < deadline:
        for i, p in enumerate(workers):
            if p.poll() is not None and p.returncode != 0:
                raise RuntimeError(f"worker {i} exited: {p.stderr.read()[:1500]}")
        if len(list(directory.glob("*."+suffix))) == total:
            return
        time.sleep(0.05)
    raise RuntimeError("barrier timeout: "+suffix)

def run(root, count, redis):
    key = "wp_mcp_ci_stress_"+secrets.token_hex(8)
    workers = []
    worker = pathlib.Path(__file__).with_name("stress-worker.php")
    wp(root, "option", "add", key+"_state", '{"state":"pending","winner":null}', "--format=json", "--autoload=no")
    try:
        with tempfile.TemporaryDirectory(prefix="mcp-ci-stress-") as tmp:
            directory = pathlib.Path(tmp)
            for i in range(count):
                workers.append(subprocess.Popen(
                    ["php", "-d", "memory_limit=96M", str(worker), root, tmp, key, str(i), str(count)],
                    stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True))
            barrier(directory, "ready", count, workers)
            start = time.monotonic()
            (directory/"go").touch()
            barrier(directory, "lock", count, workers)
            assert sum(p.read_text()=="won" for p in directory.glob("*.lock")) == 1, "mutex uniqueness"
            (directory/"cas-go").touch()
            barrier(directory, "cas", count, workers)
            assert sum(p.read_text()=="won" for p in directory.glob("*.cas")) == 1, "CAS uniqueness"
            (directory/"verify-go").touch()
            rows = []
            for p in workers:
                out, err = p.communicate(timeout=160)
                if p.returncode:
                    raise RuntimeError(err[:1500])
                rows.append(json.loads(out.strip().splitlines()[-1]))
            assert all(x["external_cache"] is redis for x in rows), "unexpected cache mode: "+repr({x["external_cache"] for x in rows})
            assert len({x["winner"] for x in rows}) == 1, "inconsistent authoritative state"
            assert sum(x["lock_won"] for x in rows) == 1
            assert sum(x["cas_won"] for x in rows) == 1
            assert next(x["worker"] for x in rows if x["cas_won"]) == rows[0]["winner"]
            times = sorted(x["lock_ms"] for x in rows)
            print(json.dumps({"workers":count,"redis":redis,"mutex_winners":1,"cas_winners":1,
                "wall_seconds":round(time.monotonic()-start,3),"lock_p50_ms":statistics.median(times),
                "lock_p95_ms":times[max(0,(95*count+99)//100-1)],"lock_max_ms":max(times),
                "peak_php_worker_mib":max(x["peak_bytes"] for x in rows)/1048576}),flush=True)
    finally:
        for p in workers:
            if p.poll() is None:
                p.kill()
            p.communicate(timeout=10)
        # Only exact randomly generated fixture keys on the disposable install.
        wp(root,"option","delete",key+"_state")
        # No successful stress round may leave the mutex behind.
        if wp(root,"eval",f'echo WP_MCP_Lock::fresh_option("{key}",false)===false?"clean":"orphan";')!="clean":
            raise RuntimeError("stress mutex left behind")

if __name__=="__main__":
    p=argparse.ArgumentParser()
    p.add_argument("--root",required=True)
    p.add_argument("--redis",action="store_true")
    args=p.parse_args()
    root=os.path.realpath(args.root)
    if wp(root,"eval",'echo wp_get_environment_type();')!="local":
        raise RuntimeError("disposable local WordPress required")
    for n in (10,50,100):
        run(root,n,args.redis)
