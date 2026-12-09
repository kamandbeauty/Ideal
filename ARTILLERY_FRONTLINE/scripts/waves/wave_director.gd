class_name WaveDirector
extends Node
## Plays a WaveSet: spawns each wave's groups on schedule, waits for the
## street to clear, pauses, and reports victory after the last wave.

signal finished
signal spawn_failed

enum Phase { IDLE, OPENING, SPAWNING, CLEARING, INTERMISSION, COMPLETE }

@export var wave_set: WaveSet

var horde: Horde
## -1 keeps standalone/custom WaveSet behavior; campaign levels set their stage.
var campaign_stage: int = -1
var phase: Phase = Phase.IDLE
var index: int = -1
var clock: float = 0.0
var queue: Array = []
var rng := RandomNumberGenerator.new()
var spawned_in_wave: int = 0
var survival: bool = false
var current_wave: WaveData


func _ready() -> void:
	rng.randomize()


func wave_count() -> int:
	return 0 if survival else (wave_set.waves.size() if wave_set else 0)


func begin(next_wave: int = 0) -> void:
	if wave_set == null or wave_set.waves.is_empty() or horde == null:
		return
	index = next_wave - 1
	phase = Phase.OPENING
	clock = wave_set.opening_delay
	horde.prepare_for(wave_at(next_wave))
	Events.intermission_started.emit(clock, next_wave)


func stop() -> void:
	phase = Phase.IDLE
	queue.clear()


## Zombies still to come in the current wave plus those alive.
func remaining() -> int:
	return queue.size() + (horde.alive_count() if horde else 0)


func _physics_process(delta: float) -> void:
	match phase:
		Phase.OPENING, Phase.INTERMISSION:
			clock -= delta
			if clock <= 0.0:
				_start_wave(index + 1)
		Phase.SPAWNING:
			clock += delta
			var wave: WaveData = current_wave
			while not queue.is_empty() and queue[0][0] <= clock and horde.alive_count() < Graphics.crowd_cap(Graphics.tier, OS.has_feature("mobile"), wave.max_alive):
				if not _spawn(queue.pop_front()):
					stop()
					spawn_failed.emit()
					return
			if queue.is_empty():
				phase = Phase.CLEARING
		Phase.CLEARING:
			if horde.alive_count() <= 0:
				_wave_cleared()


func _start_wave(wave_index: int) -> void:
	index = wave_index
	current_wave = wave_at(index)
	var wave: WaveData = current_wave
	queue = wave.schedule()
	clock = 0.0
	spawned_in_wave = 0
	horde.health_scale = minf(4.0, 1.0 + 0.045 * float(index)) if survival else (Campaign.zombie_health_scale(campaign_stage) if campaign_stage >= 0 else wave_set.health_scale(index))
	horde.speed_scale = minf(1.65, 1.0 + 0.015 * float(index)) if survival else wave_set.speed_scale(index)
	phase = Phase.SPAWNING
	Events.wave_started.emit(index, wave_count())


func _spawn(entry: Array) -> bool:
	var names: Array[String] = horde.layout.route_names()
	if names.is_empty():
		push_error("No valid zombie spawn route")
		return false
	var valid: Array[String] = []
	for candidate: String in entry[2]:
		if horde.layout.has_route(candidate):
			valid.append(candidate)
	if valid.is_empty():
		valid = names
	var route: String = valid[rng.randi() % valid.size()]
	var kind: StringName = entry[1]
	if not horde.types.has(kind):
		push_error("Unknown zombie type: " + String(kind))
		return false
	if horde.spawn(kind, route, entry[3]) == null:
		push_error("Zombie spawn failed")
		return false
	spawned_in_wave += 1
	return true


## Endless waves are generated on demand; no growing array of resources or HUD pips.
func wave_at(wave_index: int) -> WaveData:
	if survival:
		return survival_wave(wave_index)
	return wave_set.waves[wave_index]


static func survival_wave(wave_index: int) -> WaveData:
	var number: int = maxi(wave_index, 0) + 1
	var wave := WaveData.new()
	wave.max_alive = mini(50, 18 + number * 2)
	wave.intermission = maxf(4.0, 8.0 - float(number) * 0.12)
	wave.resupply_rockets = 1 if number % 2 == 0 else 0
	wave.resupply_grenades = 1
	var walkers := SpawnGroup.new()
	walkers.zombie = &"walker"
	walkers.count = mini(95, 10 + number * 3)
	walkers.interval = maxf(0.45, 1.3 - float(number) * 0.022)
	walkers.target = "any"
	wave.groups.append(walkers)
	if number >= 2:
		var runners := SpawnGroup.new()
		runners.zombie = &"runner"
		runners.count = mini(65, number * 2)
		runners.interval = maxf(0.35, 1.05 - float(number) * 0.02)
		runners.start_time = 3.0
		runners.target = "gate"
		wave.groups.append(runners)
	if number >= 4:
		var brutes := SpawnGroup.new()
		brutes.zombie = &"brute"
		brutes.count = mini(22, number / 2)
		brutes.interval = 2.8
		brutes.start_time = 8.0
		brutes.target = "wall"
		wave.groups.append(brutes)
	if number % 5 == 0:
		var boss := SpawnGroup.new()
		boss.zombie = &"boss"
		boss.count = mini(3, number / 5)
		boss.interval = 9.0
		boss.start_time = 12.0
		boss.target = "gate"
		wave.groups.append(boss)
		wave.hint_key = "wave_hint_boss"
	return wave


func _wave_cleared() -> void:
	Events.wave_cleared.emit(index, wave_count())
	if not survival and index + 1 >= wave_count():
		phase = Phase.COMPLETE
		finished.emit()
		return
	phase = Phase.INTERMISSION
	clock = current_wave.intermission
	horde.prepare_for(wave_at(index + 1))
	Events.intermission_started.emit(clock, index + 1)
