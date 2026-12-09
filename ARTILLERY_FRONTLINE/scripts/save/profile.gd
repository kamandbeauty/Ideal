extends Node
## Autoload Profile: player settings and career totals, saved as JSON.

signal changed

const DEFAULTS: Dictionary = {
	"version": 3,
	"checkpoint": {},
	"settings": {
		"language": "fa",
		"sensitivity": 1.0,
		"invert_y": false,
		"left_handed": false,
		"master_volume": 1.0,
		"sfx_volume": 1.0,
		"music_volume": 0.6,
		"quality": "auto",
		"show_fps": false,
		"screen_shake": true,
		"gun": "twin_hmg",
		"launcher": "rpg_launcher",
		"grenade": "frag_grenade",
	},
	"economy": {
		"coins": 0,
		"upgrades": {"twin_hmg": 0, "rotary_gun": 0, "dual_mauler": 0, "bushmaster": 0, "gilded_minigun": 0, "rpg_launcher": 0, "frag_grenade": 0, "heavy_rpg": 0, "blast_grenade": 0},
	},
	"stats": {
		"matches": 0,
		"victories": 0,
		"best_wave": 0,
		"kills": 0,
		"headshots": 0,
		"stages_cleared": 0,
		"mission_mask": 0,
		"survival_matches": 0,
		"survival_best_wave": 0,
		"survival_best_kills": 0,
		"survival_best_time": 0.0,
	},
}
const QUALITY_CHOICES: Array[String] = ["auto", "low", "medium", "high"]
const LANGUAGES: Array[String] = ["fa", "en"]
## The guns that can stand on the mount; the player picks one before a match.
const GUNS: Array[String] = ["twin_hmg", "rotary_gun", "dual_mauler", "bushmaster", "gilded_minigun"]
const LAUNCHERS: Array[String] = ["rpg_launcher", "heavy_rpg"]
const GRENADES: Array[String] = ["frag_grenade", "blast_grenade"]
const EQUIPMENT: Array[String] = ["twin_hmg", "rotary_gun", "dual_mauler", "bushmaster", "gilded_minigun", "rpg_launcher", "frag_grenade", "heavy_rpg", "blast_grenade"]
const MAX_UPGRADE: int = 5

var save_path: String = "user://lastwall_v1.json"
## Tests switch persistence off so they never touch a real save.
var persist: bool = true
var data: Dictionary = {}


func _enter_tree() -> void:
	load_profile()


func load_profile() -> void:
	adopt(SaveManager.load_dict(save_path) if persist else {})


## Takes a stored profile as the player's own: unknown keys dropped, missing ones filled in, every value made sane.
func adopt(stored: Dictionary) -> void:
	data = SaveManager.merge_defaults(DEFAULTS, stored)
	var saved: Variant = stored.get("checkpoint", {})
	data.checkpoint = saved.duplicate(true) if saved is Dictionary else {}
	_migrate_wave_record(stored)
	_credit_old_career(stored)
	_sanitize()
	Loc.language = data.settings.language


## V1 had two waves in stage 3 and three in metro. V2 kept that city
## layout but temporarily had eight metro waves. Map to three waves per stage,
## retaining the furthest stage and approximate progress within that stage.
## Version 3 prevents the conversion from being applied twice.
func _migrate_wave_record(stored: Dictionary) -> void:
	var raw_version: Variant = stored.get("version", 1)
	var version: int = int(raw_version) if raw_version is int or raw_version is float else 1
	if version >= 3:
		return
	var best: int = maxi(int(data.stats.best_wave), 0)
	if best == 8:
		data.stats.best_wave = 9  # Old city boss wave becomes wave three.
	elif best >= 9:
		if version <= 1 or best <= 17:
			data.stats.best_wave = best + 1
		elif best <= 41:
			var offset: int = best - 18
			var metro_stage: int = offset / 8
			var wave_in_metro: int = offset % 8 + 1
			data.stats.best_wave = 18 + metro_stage * 3 + (wave_in_metro * 3 + 7) / 8
		else:
			data.stats.best_wave = best - 14
	data.version = 3


## A save from before the siege was cut into stages only knows how far its player got through the
## eight waves in one go. Nobody is sent back to the start for that: every stage that lay wholly
## behind the best wave reached is open, and the original three for a player who had already won.
func _credit_old_career(stored: Dictionary) -> void:
	var old: Variant = stored.get("stats")
	if not (old is Dictionary) or (old as Dictionary).is_empty() or (old as Dictionary).has("stages_cleared"):
		return
	var cleared: int = Campaign.place_of(int(data.stats.best_wave)).x - 1
	if int(data.stats.victories) > 0:
		cleared = mini(3, Campaign.count())
	data.economy.coins = clampi(int(data.economy.coins), 0, 100000000)
	for id: String in EQUIPMENT:
		data.economy.upgrades[id] = clampi(int(data.economy.upgrades[id]), 0, MAX_UPGRADE)
	data.stats.stages_cleared = clampi(cleared, 0, Campaign.count())


func _sanitize() -> void:
	var settings: Dictionary = data.settings
	if not LANGUAGES.has(settings.language):
		settings.language = "fa"
	if not QUALITY_CHOICES.has(settings.quality):
		settings.quality = "auto"
	if not GUNS.has(settings.gun):
		settings.gun = GUNS[0]
	if not LAUNCHERS.has(settings.launcher):
		settings.launcher = LAUNCHERS[0]
	if not GRENADES.has(settings.grenade):
		settings.grenade = GRENADES[0]
	data.stats.stages_cleared = clampi(int(data.stats.stages_cleared), 0, Campaign.count())
	_sync_missions()
	data.economy.coins = clampi(int(data.economy.coins), 0, 100000000)
	for id: String in EQUIPMENT:
		data.economy.upgrades[id] = clampi(int(data.economy.upgrades[id]), 0, MAX_UPGRADE)
	settings.sensitivity = clampf(settings.sensitivity, 0.3, 2.5)
	for key: String in ["master_volume", "sfx_volume", "music_volume"]:
		settings[key] = clampf(settings[key], 0.0, 1.0)


## Keep the contiguous prefix for old saves and next-objective selection.
## A 30-bit mask also records victories played outside the usual sequence.
func mission_mask() -> int:
	var cap: int = (1 << Campaign.count()) - 1
	var prefix: int = (1 << clampi(int(data.stats.stages_cleared), 0, Campaign.count())) - 1
	return (clampi(int(data.stats.get("mission_mask", 0)), 0, cap) | prefix) & cap


func mission_complete(index: int) -> bool:
	return index >= 0 and index < Campaign.count() and (mission_mask() & (1 << index)) != 0


func mission_count() -> int:
	var count: int = 0
	var mask: int = mission_mask()
	for index: int in Campaign.count():
		if mask & (1 << index):
			count += 1
	return count


func _sync_missions() -> void:
	var mask: int = mission_mask()
	data.stats.mission_mask = mask
	var next: int = 0
	while next < Campaign.count() and (mask & (1 << next)) != 0:
		next += 1
	data.stats.stages_cleared = next


## Checkpoints contain stable wave boundaries, never live physics objects.
func pending_match() -> Dictionary:
	var saved: Dictionary = data.get("checkpoint", {})
	if int(saved.get("schema", 0)) != 1:
		return {}
	var next: int = int(saved.get("next_wave", -1))
	var mission: int = int(saved.get("stage", -1))
	if mission < 0 or mission >= Campaign.count() or next < 0:
		return {}
	if not bool(saved.get("survival", false)) and next >= Campaign.waves(mission).waves.size():
		return {}
	if next > 1000000 or float(saved.get("wall", 0.0)) <= 0.0:
		return {}
	if not GUNS.has(saved.get("gun")) or not LAUNCHERS.has(saved.get("launcher")) or not GRENADES.has(saved.get("grenade")):
		return {}
	if not saved.get("stats") is Dictionary or not saved.get("ammo") is Dictionary:
		return {}
	return saved.duplicate(true)


func save_checkpoint(saved: Dictionary) -> bool:
	var previous: Dictionary = data.get("checkpoint", {})
	data.checkpoint = saved.duplicate(true)
	if not save():
		data.checkpoint = previous
		push_warning("Could not save wave checkpoint")
		return false
	return true


func save() -> bool:
	if not persist:
		return true
	return SaveManager.save_dict(save_path, data)


func setting(key: String) -> Variant:
	return data.settings[key]


## `persist_now` is false while a slider is being dragged: the value takes
## effect at once but storage is written once, when the thumb lifts.
func set_setting(key: String, value: Variant, persist_now: bool = true) -> void:
	if not data.settings.has(key) or data.settings[key] == value:
		return
	data.settings[key] = value
	_sanitize()
	if key == "language":
		Loc.language = data.settings.language
		Events.language_changed.emit()
	if persist_now:
		save()
	changed.emit()
	Events.settings_changed.emit()


## The base is paid for victory; combat and cleared waves earn a bounded
## performance bonus even on defeat. A zero-action loss earns nothing.
static func reward_for(stats: Dictionary) -> int:
	var won: bool = bool(stats.get("victory", false))
	var kills: int = clampi(int(stats.get("kills", 0)), 0, 150)
	var headshots: int = clampi(int(stats.get("headshots", 0)), 0, mini(kills, 50))
	var waves: int = clampi(int(stats.get("waves_cleared", 0)), 0, 10)
	var shots: int = maxi(int(stats.get("shots", 0)), 0)
	var hits: int = clampi(int(stats.get("hits", 0)), 0, shots)
	var accuracy_bonus: int = roundi(30.0 * float(hits) / float(shots)) if shots > 0 else 0
	var wall_bonus: int = roundi(40.0 * clampf(float(stats.get("wall_left", 0.0)), 0.0, 1.0)) if won else 0
	var base: int = 100 + 50 * clampi(int(stats.get("stage", 0)), 0, Campaign.count() - 1) if won else 0
	return base + kills * 2 + headshots * 2 + waves * 10 + accuracy_bonus + wall_bonus


## The alternate loadouts are independent copies, never mutations of shared resources.
func launcher_data(id: String) -> WeaponData:
	var base: WeaponData = load("res://resources/weapons/rpg_launcher.tres")
	if id != "heavy_rpg":
		return base
	var variant: WeaponData = base.duplicate(true) as WeaponData
	variant.id = &"heavy_rpg"
	variant.name_key = "heavy_rpg"
	variant.damage = 330.0
	variant.reload_time = 4.2
	variant.reserve = 2
	variant.explosion = base.explosion.duplicate(true) as ExplosionData
	variant.explosion.damage = 290.0
	variant.explosion.radius = 6.8
	return variant


func grenade_variant(id: String, base: GrenadeData) -> GrenadeData:
	if id != "blast_grenade":
		return base
	var variant: GrenadeData = base.duplicate(true) as GrenadeData
	variant.id = &"blast_grenade"
	variant.name_key = "blast_grenade"
	variant.carried = 2
	variant.capacity = 4
	variant.cooldown = 1.4
	variant.explosion = base.explosion.duplicate(true) as ExplosionData
	variant.explosion.damage = 310.0
	variant.explosion.radius = 6.4
	return variant


func upgrade_level(id: String) -> int:
	return int(data.economy.upgrades.get(id, 0)) if EQUIPMENT.has(id) else 0


func upgrade_cost(id: String) -> int:
	if not EQUIPMENT.has(id) or upgrade_level(id) >= MAX_UPGRADE:
		return 0
	return 100 * (upgrade_level(id) + 1)


## Save the balance and level together. Failed storage must not grant a free upgrade.
func buy_upgrade(id: String) -> bool:
	var cost: int = upgrade_cost(id)
	if cost <= 0 or int(data.economy.coins) < cost:
		return false
	data.economy.coins -= cost
	data.economy.upgrades[id] += 1
	if not save():
		data.economy.coins += cost
		data.economy.upgrades[id] -= 1
		return false
	changed.emit()
	return true


func record_match(stats: Dictionary) -> void:
	# Checkpoint removal and the reward are persisted together.
	data.checkpoint = {}
	var totals: Dictionary = data.stats
	data.economy.coins = mini(100000000, int(data.economy.coins) + reward_for(stats))
	totals.matches += 1
	if stats.get("survival", false):
		totals.survival_matches += 1
		totals.survival_best_wave = maxi(int(totals.survival_best_wave), int(stats.get("waves_cleared", 0)))
		totals.survival_best_kills = maxi(int(totals.survival_best_kills), int(stats.get("kills", 0)))
		totals.survival_best_time = maxf(float(totals.survival_best_time), float(stats.get("time", 0.0)))
		totals.kills += maxi(0, int(stats.get("kills", 0)))
		totals.headshots += maxi(0, int(stats.get("headshots", 0)))
		if not save():
			push_warning("Could not save survival record")
		changed.emit()
		return
	if stats.get("victory", false):
		totals.victories += 1
	# The record is kept in waves of the whole siege, so that the second wave of stage 2 beats the third of stage 1.
	totals.best_wave = maxi(totals.best_wave, int(stats.get("wave_overall", stats.get("wave", 0))))
	# Every victory counts, even when the player starts on a later mission.
	var mission: int = int(stats.get("stage", -1))
	if stats.get("victory", false) and mission >= 0 and mission < Campaign.count():
		totals.mission_mask = mission_mask() | (1 << mission)
		_sync_missions()
	totals.kills += int(stats.get("kills", 0))
	totals.headshots += int(stats.get("headshots", 0))
	if not save():
		push_warning("Could not save campaign record")
	changed.emit()


func reset() -> void:
	data = DEFAULTS.duplicate(true)
	Loc.language = data.settings.language
	save()
	changed.emit()
	Events.settings_changed.emit()
