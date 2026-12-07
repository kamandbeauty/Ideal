import { Webhook } from "npm:standardwebhooks@1.0.0";

const endpoint = "https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber";
const errorResponse = (status: number) => Response.json({
  error: {
    http_code: status,
    message: status === 401 ? "Invalid webhook signature" : "SMS delivery unavailable",
  },
}, { status });

interface SmsEvent {
  user?: { phone?: string };
  sms?: { otp?: string };
}

Deno.serve(async (request) => {
  if (request.method !== "POST") return new Response(null, { status: 405 });
  const signedSecret = Deno.env.get("SEND_SMS_HOOK_SECRET");
  if (!signedSecret?.startsWith("v1,whsec_")) return errorResponse(503);

  let event: SmsEvent;
  try {
    const raw = await request.text();
    if (raw.length > 32_768) return errorResponse(400);
    event = new Webhook(signedSecret.slice("v1,whsec_".length)).verify(
      raw,
      Object.fromEntries(request.headers),
    ) as SmsEvent;
  } catch {
    return errorResponse(401);
  }

  const phone = event?.user?.phone?.replace(/^\+/, "");
  const otp = event?.sms?.otp;
  if (!phone || !/^989\d{9}$/.test(phone) || !otp || !/^\d{6}$/.test(otp)) return errorResponse(400);

  const username = Deno.env.get("MELIPAYAMAK_USERNAME");
  const password = Deno.env.get("MELIPAYAMAK_PASSWORD");
  const bodyId = Deno.env.get("MELIPAYAMAK_BODY_ID");
  if (!username || !password || !bodyId || !/^[1-9]\d*$/.test(bodyId)) return errorResponse(503);

  try {
    const response = await fetch(endpoint, {
      method: "POST",
      body: new URLSearchParams({username, password, to: "0" + phone.slice(2), text: otp, bodyId}),
      redirect: "error",
      signal: AbortSignal.timeout(3_500),
    });
    if (!response.ok) return errorResponse(502);
    const result = await response.json();
    if (Number(result.RetStatus) !== 1 || !/^[1-9]\d*$/.test(String(result.Value ?? ""))) {
      return errorResponse(502);
    }
    return new Response(null, { status: 200 });
  } catch {
    return errorResponse(502);
  }
});
