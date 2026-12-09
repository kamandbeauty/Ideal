extends Node
## Self-driving run of the real game for CI: plays through menu, combat with
## every weapon and the sight drawn in, the gate falling and the defeat screen,
## then lays the game out on a 20:9 phone with a camera cut-out and on a 4:3
## tablet, fights with the other gun and opens the second stage, saving a
## screenshot at each step and a JSON report. Started with `-- --smoke`; never
## part of an exported build.
##
## Every picture is filed under how it came about, so nobody has to guess what it proves:
##   screen  - a menu of the real game, opened by this driver;
##   play    - the real game: the siege runs by its own rules and the weapons are worked through the
##             touch path (between pictures the siege is advanced without drawing);
##   slowed  - the same, with the clock slowed so a software renderer can catch a moment that lasts a few frames;
##   staged  - zombies or damage placed by this driver; what happens next is the game's own doing;
##   preview - a screen shown with figures this driver made up.

const OUT: String = "res://documentation/qa/"
const KINDS: Array[String] = ["screen", "play", "slowed", "staged", "preview"]
## A camera cut-out on the left edge of a phone held in landscape, in canvas units (about 90 px of a 2400 x 1080 screen).
const CUTOUT: float = 68.0
## The quality tier every picture is taken on: the one a phone starts with.
const PICTURE_TIER: String = "medium"

var game: Node
var level: CityLevel
var failures: Array[String] = []
var shots: Array[String] = []
var kinds: Dictionary = {}
var notes: Dictionary = {}
var checks: int = 0


func _ready() -> void:
	process_mode = Node.PROCESS_MODE_ALWAYS
	game = get_parent()
	DirAccess.make_dir_recursive_absolute(ProjectSettings.globalize_path(OUT))
	Profile.persist = false
	Profile.load_profile()
	# Quality stays on "auto", as a new player has it, but "auto" is made to mean what it means on a phone, and
	# the governor is switched off: it would answer the software renderer's few frames a second by lowering the
	# resolution and then the tier, and the later pictures would show a different game from the earlier ones.
	Profile.set_setting("quality", "auto", false)
	Graphics.governor = false
	Graphics.auto_tier = PICTURE_TIER
	Graphics.apply_preference()
	_run.call_deferred()


func check(condition: bool, message: String) -> void:
	checks += 1
	if not condition:
		failures.append(message)
		push_error("SMOKE FAIL: " + message)


func frames(count: int) -> void:
	for index: int in count:
		await get_tree().process_frame


## Transitions are genuinely asynchronous, and take longer on some machines.
func wait_transition() -> void:
	var frames_waited: int = 0
	while game.transitioning and frames_waited < 1200:
		await get_tree().process_frame
		frames_waited += 1
	check(not game.transitioning, "the transition finishes without getting stuck")
	await get_tree().process_frame


func shot(shot_name: String, kind: String = "play") -> void:
	assert(KINDS.has(kind))
	if DisplayServer.get_name() == "headless":
		# Nothing is drawn without a display; keep the sequence so the logic can still be exercised.
		await frames(1)
		print("SMOKE shot ", shot_name, " skipped (headless)")
		return
	await RenderingServer.frame_post_draw
	var image: Image = get_viewport().get_texture().get_image()
	var path: String = OUT + shot_name + ".png"
	var error: int = image.save_png(path)
	check(error == OK, "screenshot %s saved" % shot_name)
	shots.append(shot_name + ".png")
	kinds[shot_name + ".png"] = kind
	print("SMOKE shot ", shot_name, " ", image.get_size(), " ", kind)


## Advances the siege without rendering, to reach a moment worth looking at.
func simulate(seconds: float, step: float = 1.0 / 30.0) -> void:
	var left: float = seconds
	while left > 0.0 and not level.over:
		var delta: float = minf(step, left)
		level.director._physics_process(delta)
		level.horde._physics_process(delta)
		level.defense._physics_process(delta)
		# The match clock normally runs with the drawn frames; skipped time counts too.
		if level.running:
			level.stats.time += delta
		left -= delta


## The attacker nearest the gunner, optionally only those on one target ("gate" or "wall").
func _nearest_attacker(target: String = "") -> Zombie:
	var best: Zombie = null
	for zombie: Zombie in level.horde.active:
		if zombie.alive and zombie.state == Zombie.State.ATTACK and (target == "" or (zombie.slot != null and zombie.slot.target == target)):
			if best == null or zombie.position.length() < best.position.length():
				best = zombie
	return best


func _physics_frames(count: int) -> void:
	for index: int in count:
		await get_tree().physics_frame


## Waits for the physics step in which the next round leaves the gun. The picture taken straight
## after it shows that round's muzzle flash: a flash is never put out before it has been drawn once.
func _next_round(gun: Weapon) -> void:
	var fired: int = gun.state.shots
	var waited: int = 0
	while gun.state.shots == fired and waited < 240:
		await get_tree().physics_frame
		waited += 1


## Figures for the result screen of a stage that was won, which agree with each other and with the game's
## own data: every zombie of every wave of that stage is dead, and no more explosives were used than the
## gunner is handed in it.
func _victory_figures(stage: int) -> Dictionary:
	var waves: WaveSet = Campaign.waves(stage)
	var launcher: WeaponData = level.defender.weapons[1].data
	var stats := MatchStats.new()
	var rockets_handed: int = launcher.magazine_size + launcher.reserve
	var grenades_handed: int = level.defender.grenade_data.carried
	for index: int in waves.waves.size():
		var wave: WaveData = waves.waves[index]
		stats.special_kills += wave.total() - wave.count_of(&"walker")
		stats.bosses += wave.count_of(&"boss")
		# Nothing is handed out after the last wave.
		if index + 1 < waves.waves.size():
			rockets_handed += wave.resupply_rockets
			grenades_handed += wave.resupply_grenades
	stats.stage = stage
	stats.waves_before = waves.waves_before
	stats.kills = waves.total_zombies()
	stats.wave = waves.waves.size()
	stats.waves_total = waves.waves.size()
	stats.waves_cleared = waves.waves.size()
	stats.victory = true
	stats.rockets = mini(2 + stage * 3, rockets_handed)
	stats.grenades = mini(2 + stage * 2, grenades_handed)
	# About four kills to an explosive, as in the play-through above; a quarter of the rest by headshot.
	stats.blast_kills = (stats.rockets + stats.grenades) * 4
	stats.headshots = (stats.kills - stats.blast_kills) / 4
	# The later stages field tougher kinds: more rounds to a kill.
	stats.shots = stats.kills * (8 + 3 * stage)
	stats.hits = stats.shots * 47 / 100
	# Inside the band the simulated sieges of the test suite finish each stage in.
	stats.time = [110.0, 181.0, 172.0][clampi(stage, 0, 2)]
	stats.wall_left = 0.82
	stats.gate_left = 0.37
	check(stats.blast_kills + stats.headshots <= stats.kills and stats.special_kills <= stats.kills and stats.bosses <= stats.special_kills,
		"the figures made up for stage %d agree with each other" % (stage + 1))
	return stats.to_dict()


## Resizes the window and waits for the canvas to take the shape the stretch settings give it there.
func _resize(window_size: Vector2i, canvas: Vector2) -> bool:
	get_window().size = window_size
	for index: int in 20:
		await frames(1)
		if (get_viewport().get_visible_rect().size - canvas).length() < 3.0:
			await frames(3)
			return true
	return false


## Everything the HUD draws that is not a full-screen overlay: [name, rectangle].
func _hud_parts() -> Array:
	var view: Vector2 = get_viewport().get_visible_rect().size
	var parts: Array = []
	for child: Node in game.hud.root.get_children():
		var control := child as Control
		if control == null or not control.is_visible_in_tree() or control.modulate.a <= 0.01:
			continue
		var box: Rect2 = control.get_global_rect()
		if box.size.x <= 1.0 or box.size.y <= 1.0 or box.size.x >= view.x - 1.0:
			continue
		# The sight and the kill marks belong to the middle of the picture, not to its edges.
		if control == game.hud.crosshair:
			continue
		parts.append([String(control.name), box])
	return parts


## Checks that the HUD keeps clear of the cut-outs and of the screen's edges, and that the thumb controls are whole.
func _check_hud(label: String, cutouts: Vector2) -> void:
	var view: Vector2 = get_viewport().get_visible_rect().size
	var outside: Array[String] = []
	var under: Array[String] = []
	var leftmost: float = view.x
	var rightmost: float = 0.0
	for part: Array in _hud_parts():
		var box: Rect2 = part[1]
		leftmost = minf(leftmost, box.position.x)
		rightmost = maxf(rightmost, box.end.x)
		if box.position.x < -0.5 or box.position.y < -0.5 or box.end.x > view.x + 0.5 or box.end.y > view.y + 0.5:
			outside.append("%s %s" % [part[0], str(box)])
		if box.position.x < cutouts.x + 19.5 or box.end.x > view.x - cutouts.y - 19.5:
			under.append("%s %s" % [part[0], str(box)])
	check(outside.is_empty(), "%s: every part of the HUD is on the screen (%s)" % [label, str(outside)])
	check(under.is_empty(), "%s: no part of the HUD is under a cut-out or within 20 units of one (%s)" % [label, str(under)])
	var buttons: Array = [game.hud.fire_button, game.hud.reload_button, game.hud.grenade_button, game.hud.pause_button, game.hud.zoom_button]
	var whole: bool = true
	for button: HudWidgets.RoundButton in buttons:
		var at: Vector2 = button.center()
		if at.x - button.radius < cutouts.x or at.x + button.radius > view.x - cutouts.y or at.y - button.radius < 0.0 or at.y + button.radius > view.y:
			whole = false
	check(whole, "%s: FIRE, RELOAD, GRENADE, the sight button and PAUSE are whole and clear of the cut-outs" % label)
	var apart: bool = true
	for first: int in buttons.size():
		for second: int in range(first + 1, buttons.size()):
			var one: HudWidgets.RoundButton = buttons[first]
			var other: HudWidgets.RoundButton = buttons[second]
			if one.center().distance_to(other.center()) < one.radius + other.radius + 4.0:
				apart = false
	check(apart, "%s: the thumb buttons do not touch each other" % label)
	check(game.hud.fire_button.radius >= 80.0, "%s: FIRE keeps its size" % label)
	notes[label] = {
		"canvas": [snappedf(view.x, 0.1), snappedf(view.y, 0.1)], "cutouts": [cutouts.x, cutouts.y],
		"hud_from": snappedf(leftmost, 0.1), "hud_to": snappedf(rightmost, 0.1),
		"fire": [snappedf(game.hud.fire_button.center().x, 0.1), snappedf(game.hud.fire_button.center().y, 0.1)],
	}


## Checks that everything a menu shows that can be read or pressed is on the screen and clear of the cut-outs.
func _check_menu(label: String, cutouts: Vector2) -> void:
	var view: Vector2 = get_viewport().get_visible_rect().size
	var wrong: Array[String] = []
	var seen: int = 0
	var pending: Array[Node] = [game.menus.holder]
	while not pending.is_empty():
		var node: Node = pending.pop_back()
		for child: Node in node.get_children():
			pending.append(child)
		var control := node as Control
		if control == null or not control.is_visible_in_tree():
			continue
		if not (control is BaseButton or control is Label or control.has_method("flip") or control.has_method("set_from")):
			continue
		var box: Rect2 = control.get_global_rect()
		if box.size.x <= 0.0 or box.size.y <= 0.0:
			continue
		seen += 1
		if box.position.x < cutouts.x - 0.5 or box.end.x > view.x - cutouts.y + 0.5 or box.position.y < -0.5 or box.end.y > view.y + 0.5:
			wrong.append("%s %s" % [control.name, str(box)])
	check(seen > 0 and wrong.is_empty(), "%s: all %d texts and controls of the %s screen are on the screen and clear of the cut-outs (%s)"
		% [label, seen, game.menus.screen, str(wrong)])


## The same game on other screens. The window is resized, so the canvas takes the shape the stretch
## settings give it there: 1800 x 810 on a 20:9 phone, 1440 x 1080 on a 4:3 tablet.
func _other_screens() -> void:
	var base: Vector2i = get_window().size
	notes["window"] = [base.x, base.y]

	# A 20:9 phone held in landscape with its camera cut-out on the left.
	var phone: bool = await _resize(Vector2i(base.x, int(round(float(base.x) * 9.0 / 20.0))), Vector2(1800.0, 810.0))
	check(phone, "the window takes the shape of a 20:9 phone and the canvas becomes 1800 x 810")
	if phone:
		var cutouts := Vector2(CUTOUT, 0.0)
		game.hud.inset_override = cutouts
		game.menus.inset_override = cutouts
		game.menus.show_settings("main")
		await frames(4)
		_check_menu("phone_20x9_settings", cutouts)
		await shot("24-phone-20x9-settings", "screen")
		game.menus.show_main()
		await frames(3)
		_check_menu("phone_20x9_menu", cutouts)
		# The English title stands on the left, next to the cut-out.
		Profile.set_setting("language", "en")
		await frames(3)
		_check_menu("phone_20x9_menu_en", cutouts)
		Profile.set_setting("language", "fa")
		await frames(2)

		game.start_match()
		await wait_transition()
		level = game.level
		check(level != null and level.running, "a second match starts on the 20:9 screen")
		level.defender.aim.set_aim(40.0, -8.5)
		simulate(36.0)
		var extra: int = 0
		while level.horde.attackers("gate") < 2 and extra < 40:
			simulate(1.0)
			extra += 1
		var victim: Zombie = _nearest_attacker("gate")
		if victim != null:
			_aim_at(victim.position + Vector3(0.0, 1.15, 0.0))
		await frames(4)
		_check_hud("phone_20x9", cutouts)
		# FIRE is pressed where it is drawn on this screen.
		var gun: TwinHmg = level.defender.weapon as TwinHmg
		var fired: int = level.stats.shots
		game.hud.touch_down(0, game.hud.fire_button.center())
		await _physics_frames(14)
		await _next_round(gun)
		await shot("25-phone-20x9-play")
		await _physics_frames(10)
		game.hud.touch_up(0)
		check(level.stats.shots > fired, "FIRE works where it is drawn on the 20:9 screen")
		check(game.hud.role_at(game.hud.fire_button.center()) == "fire" and game.hud.role_at(Vector2(900.0, 300.0)) == "aim",
			"the right thumb finds FIRE and the middle of the screen aims")

		# Left-handed: the thumb controls change sides, and FIRE now sits by the cut-out.
		Profile.set_setting("left_handed", true)
		await frames(4)
		_check_hud("phone_20x9_left_handed", cutouts)
		check(game.hud.fire_button.center().x < 900.0, "left-handed, FIRE is under the left thumb")
		await shot("26-phone-20x9-left-handed")
		Profile.set_setting("left_handed", false)
		await frames(3)
	game.hud.inset_override = Vector2(-1.0, -1.0)
	game.menus.inset_override = Vector2(-1.0, -1.0)

	# A 4:3 tablet: the canvas grows upward instead of sideways.
	var tablet: bool = await _resize(Vector2i(int(round(float(base.y) * 4.0 / 3.0)), base.y), Vector2(1440.0, 1080.0))
	check(tablet, "the window takes the shape of a 4:3 tablet and the canvas becomes 1440 x 1080")
	if tablet:
		if game.mode != 1:
			game.start_match()
			await wait_transition()
			level = game.level
			simulate(30.0)
		await frames(4)
		_check_hud("tablet_4x3", Vector2.ZERO)
		await shot("27-tablet-4x3-play")
		game.pause()
		await frames(3)
		_check_menu("tablet_4x3_pause", Vector2.ZERO)
		game.resume()
		await frames(2)
	if game.mode != 0:
		game.to_menu()
		await wait_transition()
	if tablet:
		_check_menu("tablet_4x3_menu", Vector2.ZERO)
		await shot("28-tablet-4x3-menu", "screen")

	var restored: bool = await _resize(base, Vector2(1440.0, 810.0))
	check(restored and game.menus.screen == "main", "back on the 16:9 screen the title is laid out again")
	_check_menu("back_on_16x9_menu", Vector2.ZERO)


## The heaviest the game gets, measured: as many zombies alive as the last wave of the last stage allows at once, most of
## them at the gate and the wall, with the gun firing into them. The figures belong to the machine that
## ran this, not to a phone; under a software renderer the frame time is the renderer's, not the game's.
func _peak_load() -> void:
	game.start_match()
	await wait_transition()
	level = game.level
	level.director.stop()
	var last_stage: WaveSet = Campaign.waves(Campaign.count() - 1)
	var cap: int = last_stage.waves[last_stage.waves.size() - 1].max_alive
	var mix: Array[StringName] = [&"walker", &"runner", &"walker", &"walker", &"runner", &"walker", &"walker", &"brute"]
	var routes: Array[String] = ["avenue_left", "avenue_right", "ring_left", "ring_right"]
	level.horde.spawn(&"boss", "avenue_left", "gate")
	var sent: int = 0
	while level.horde.alive_count() < cap and sent < 200:
		level.horde.spawn(mix[sent % mix.size()], routes[sent % routes.size()], "any")
		sent += 1
	var waited: float = 0.0
	while waited < 160.0 and level.horde.attackers() < 30:
		level.defense.gate_health = level.defense.data.gate_max_health
		level.defense.wall_health = level.defense.data.wall_max_health
		simulate(0.5)
		waited += 0.5
	check(level.horde.alive_count() == cap, "the field holds as many zombies as the last wave allows at once (%d of %d)" % [level.horde.alive_count(), cap])
	check(level.horde.attackers() >= 30, "and most of them have reached the gate and the wall (%d striking)" % level.horde.attackers())
	_aim_at(level.layout.gate_center + Vector3(0.0, 1.2, 0.0))
	await frames(6)
	game.hud.touch_down(40, game.hud.fire_button.center())
	# The engine's timers report the worst frame and the worst physics tick of the last full second, so
	# the crowd is left fighting for a good two seconds before they are read.
	var started: int = Time.get_ticks_msec()
	while Time.get_ticks_msec() - started < 2400:
		level.defense.gate_health = level.defense.data.gate_max_health
		level.defense.wall_health = level.defense.data.wall_max_health
		await frames(1)
	var sample: Dictionary = Graphics.snapshot()
	sample["worst_frame_ms_in_a_second"] = snappedf(Performance.get_monitor(Performance.TIME_PROCESS) * 1000.0, 0.01)
	sample["worst_physics_tick_ms_in_a_second"] = snappedf(Performance.get_monitor(Performance.TIME_PHYSICS_PROCESS) * 1000.0, 0.01)
	sample["alive"] = level.horde.alive_count()
	sample["striking"] = level.horde.attackers()
	sample["zombie_nodes"] = level.horde.created
	sample["what"] = "the cap of the last wave of the last stage alive at once, gun firing; measured on the machine that ran this, not on a phone"
	notes["peak_load"] = sample
	await shot("29-peak-crowd", "staged")
	game.hud.touch_up(40)
	check(int(sample.orphan_nodes) == 0, "no node has been left outside the scene tree (%d)" % int(sample.orphan_nodes))
	game.to_menu()
	await wait_transition()
	level = game.level


## The living zombie furthest from the gun that the gunner can see and lay the sight on.
func _farthest_in_sight() -> Zombie:
	var eye: Vector3 = level.defender.eye_position()
	var space: PhysicsDirectSpaceState3D = level.get_world_3d().direct_space_state
	var best: Zombie = null
	for zombie: Zombie in level.horde.active:
		var chest: Vector3 = zombie.position + Vector3(0.0, 1.2, 0.0)
		if not zombie.alive or not level.defender.can_aim_at(chest):
			continue
		if not space.intersect_ray(PhysicsRayQueryParameters3D.create(eye, chest, Layers.WORLD)).is_empty():
			continue
		if best == null or zombie.position.distance_to(eye) > best.position.distance_to(eye):
			best = zombie
	return best


## The sight drawn in, through its button on the HUD: the furthest zombie in view comes close.
func _sight() -> void:
	var defender: Defender = level.defender
	var far: Zombie = _farthest_in_sight()
	if far != null:
		_aim_at(far.position + Vector3(0.0, 1.2, 0.0))
		notes["sight_target_m"] = snappedf(far.position.distance_to(defender.eye_position()), 0.1)
	await frames(3)
	var naked: float = defender.view_fov()
	game.hud.touch_down(3, game.hud.zoom_button.center())
	game.hud.touch_up(3)
	check(defender.zoomed, "the sight button draws the sight in")
	var glide: int = 0
	while defender.zoom < 0.999 and glide < 240:
		await frames(1)
		glide += 1
	# It has walked on meanwhile: the sight is laid on it again, as a gunner would.
	if far != null and far.alive:
		_aim_at(far.position + Vector3(0.0, 1.2, 0.0))
	await frames(3)
	var drawn: float = defender.view_fov()
	check(is_equal_approx(defender.zoom, 1.0) and absf(drawn - defender.aim_settings.fov_at(defender.aim_settings.zoom_factor)) < 0.01,
		"through it the street is %.1f times closer (a field of %.1f degrees instead of %.1f)" % [defender.aim_settings.zoom_factor, drawn, naked])
	check(game.hud.zoom_button.lit and game.hud.scope.visible, "the HUD shows that the sight is in")
	notes["sight"] = {"magnification": defender.aim_settings.zoom_factor, "field_of_view": snappedf(drawn, 0.1), "naked_field_of_view": snappedf(naked, 0.1)}
	await shot("30-sight-drawn-in")
	var rail: Rect2 = game.hud.zoom_slider.get_global_rect()
	game.hud.touch_down(9, Vector2(rail.get_center().x, rail.position.y + HudWidgets.ZoomSlider.TOP_PAD))
	game.hud.touch_up(9)
	await frames(20)
	check(absf(defender.magnification() - defender.aim_settings.zoom_max_factor) < 0.05,
		"the adjustable zoom reaches the higher magnification")
	await shot("30a-sight-maximum-zoom")
	game.hud.touch_down(3, game.hud.zoom_button.center())
	game.hud.touch_up(3)
	glide = 0
	while defender.zoom > 0.001 and glide < 240:
		await frames(1)
		glide += 1
	await frames(2)
	check(not defender.zoomed and absf(defender.view_fov() - naked) < 0.01 and not game.hud.scope.visible, "a second press lets it out again")


## The other gun: chosen in the armory, where the street behind the menu shows it at once, then
## fired at the gate through the touch path like the first.
func _six_barrels() -> void:
	level = game.level
	game.menus.show_arsenal()
	await frames(2)
	check(game.menus.screen == "arsenal" and game.menus.gun_choices != null and game.menus.gun_choices.buttons.size() == Profile.GUNS.size(),
		"the armory offers the guns")
	for i: int in Profile.GUNS.size():
		game.menus.gun_choices.buttons[i].pressed.emit()
		await frames(4)
		check(game.menus.weapon_photo.texture.resource_path.ends_with("stand_%s_cutout.png" % Profile.GUNS[i]), "the armory previews " + Profile.GUNS[i])
		await shot("40-armory-" + Profile.GUNS[i], "screen")
	game.menus.gun_choices.buttons[1].pressed.emit()
	await frames(4)
	check(String(Profile.setting("gun")) == "rotary_gun" and level.defender.weapon is RotaryGun, "a tap on the six-barrel gun stands it on the mount behind the menu")
	_check_menu("title_six_barrel", Vector2.ZERO)
	await shot("31-title-six-barrel", "screen")
	game.start_match()
	await wait_transition()
	level = game.level
	var gun := level.defender.weapon as RotaryGun
	check(level.running and gun != null, "the match is fought with it")
	if gun != null:
		level.defender.aim.set_aim(40.0, -8.5)
		simulate(36.0)
		var extra: int = 0
		while level.horde.attackers("gate") < 2 and extra < 40:
			simulate(1.0)
			extra += 1
		var victim: Zombie = _nearest_attacker("gate")
		if victim != null:
			_aim_at(victim.position + Vector3(0.0, 1.15, 0.0))
		await frames(4)
		var fired: int = level.stats.shots
		var kills: int = level.stats.kills
		game.hud.touch_down(0, game.hud.fire_button.center())
		# The barrels run up before the first round; the picture is taken with the gun at speed.
		await _next_round(gun)
		await _physics_frames(10)
		await _next_round(gun)
		await shot("32-six-barrel-firing")
		check(gun.spin_fraction() >= 0.999, "the barrels are at speed")
		check(gun.flash.visible, "a muzzle flame is on screen while it fires")
		check(gun.casings.ejected > 0, "it throws its brass")
		await _physics_frames(60)
		game.hud.touch_up(0)
		notes["six_barrel_shots"] = level.stats.shots - fired
		notes["six_barrel_kills"] = level.stats.kills - kills
		check(level.stats.shots - fired >= 20, "a second and a half on the trigger, the run-up included, is more than twenty rounds (%d)" % (level.stats.shots - fired))
		check(victim != null and level.stats.kills > kills, "and it kills at the gate")
	game.to_menu()
	await wait_transition()
	level = game.level
	# Back to the gun a new player has.
	game.menus.show_arsenal()
	await frames(2)
	game.menus.gun_choices.buttons[0].pressed.emit()
	await frames(3)
	check(String(Profile.setting("gun")) == "twin_hmg" and level.defender.weapon is TwinHmg, "the twin gun goes back on the mount")


## Review all five actual loadouts from the gunner's view, not just the two
## featured in the play-through. The shots are visual evidence, not device tests.
func _weapon_visual_review() -> void:
	game.start_match()
	await wait_transition()
	level = game.level
	level.director.stop()
	level.defender.aim.set_aim(0.0, -5.0)
	level.defender._apply_aim()
	for id: String in Profile.GUNS:
		if level.defender.gun_id() != id:
			level.defender.mount_gun(id)
		await frames(3)
		check(level.defender.gun_id() == id, "%s stands on the mount for visual review" % id)
		await shot("39-weapon-" + id)
	# Leave the match alive: _second_stage builds victory figures from its defender
	# before returning to the menu itself.


## The stage after the first. The driver has not won the first stage under rendering, so it writes that win
## into the profile itself; what the title screen and the match then show is the game's own doing.
func _second_stage() -> void:
	var career: Dictionary = (Profile.data.stats as Dictionary).duplicate(true)
	Profile.record_match(_victory_figures(0))
	game.to_menu()
	await wait_transition()
	game.menus.show_arsenal()
	await frames(2)
	var choices: MenuWidgets.Choices = game.menus.stage_choices
	check(int(Profile.data.stats.stages_cleared) == 1 and not choices.is_locked(1) and not choices.is_locked(2),
		"all stages remain available after the first win")
	choices.buttons[1].pressed.emit()
	await frames(4)
	check(game.stage == 1 and game.menus.stage_choices.selected == 1, "a tap picks the second stage")
	_check_menu("title_second_stage", Vector2.ZERO)
	await shot("34-title-second-stage", "preview")
	game.start_match()
	await wait_transition()
	level = game.level
	var waves: WaveSet = Campaign.waves(1)
	check(level.running and level.stage == 1 and level.director.wave_count() == waves.waves.size(), "PLAY starts the second stage on its own %d waves" % waves.waves.size())
	check(is_equal_approx(level.defense.wall_fraction(), 1.0) and is_equal_approx(level.defense.gate_fraction(), 1.0), "on a whole wall and gate")
	# Its first wave coming through the court mouth, the brutes among it.
	var waited: float = 0.0
	while level.director.index < 0 and waited < 30.0:
		simulate(0.5)
		waited += 0.5
	simulate(20.0)
	await frames(4)
	check(level.director.index == 0 and level.horde.alive_count() > 0, "its first wave is on the field")
	check(game.hud.banner.text == Loc.t("stage_wave", [2, 1]), "under a banner that names the stage (%s)" % game.hud.banner.text)
	var brutes: int = 0
	for zombie: Zombie in level.horde.active:
		if zombie.alive and zombie.data.id == &"brute":
			brutes += 1
	notes["second_stage"] = {"waves": waves.waves.size(), "zombies": waves.total_zombies(), "alive_20s_into_its_first_wave": level.horde.alive_count(),
		"brutes_among_them": brutes, "opened_by": "a first-stage win the driver wrote into the profile"}
	await shot("35-second-stage-begins", "staged")
	# The profile goes back to what the play-through itself earned.
	Profile.data.stats = career
	game.to_menu()
	await wait_transition()
	level = game.level
	game.menus.show_arsenal()
	await frames(2)
	check(game.stage == 1 and level.stage == 1 and not game.menus.stage_choices.is_locked(1),
		"stages stay open when the career preview is restored")


## A real start from the hospital district, plus a view of the new battlefield.
func _hospital_stage() -> void:
	game.to_menu()
	await wait_transition()
	game.menus.show_campaign()
	await frames(2)
	game.menus.stage_choices.buttons[3].pressed.emit()
	await frames(3)
	check(game.stage == 3 and game.menus.stage_choices.buttons[3].visible, "the hospital map selects the fourth stage")
	await shot("43-hospital-map", "screen")
	game.start_match()
	await wait_transition()
	level = game.level
	check(level.stage == 3 and level.geometry.name == "Geometry" and level.geometry.find_child("HospitalMain", true, false) != null,
		"stage four loads the actual hospital scene")
	check(level.wave_set == Campaign.waves(3) and level.horde.layout == level.layout, "the hospital has its own waves and routes")
	await frames(8)
	await shot("44-hospital-stage", "play")
	# Capture each near door and the storeys above it from the real gunner's view.
	level.defender.aim.set_aim(-48.0, 7.0)
	await frames(4)
	await shot("44a-hospital-left-wing", "play")
	level.defender.aim.set_aim(48.0, 7.0)
	await frames(4)
	await shot("44b-hospital-right-wing", "play")
	level.defender.aim.set_aim(0.0, -5.0)
	await frames(4)
	simulate(20.0)
	await frames(6)
	check(level.horde.spawned_total > 0, "the fourth stage sends attackers")
	await shot("45-hospital-attack", "play")
	# Stage six, actual final-wave spawn, then stage the boss in camera view
	# to document the heavy-strike warning rather than claim a live encounter.
	game.to_menu()
	await wait_transition()
	game.select_stage(5)
	game.start_match()
	await wait_transition()
	level = game.level
	level.director._start_wave(2)
	simulate(4.2)
	var quarantine: QuarantineBrute = level.horde.boss as QuarantineBrute
	check(quarantine != null, "stage six final wave spawns the hospital boss")
	if quarantine != null:
		level.horde.find_place(quarantine)
		quarantine.position = Vector3(0.0, 0.0, -35.0)
		quarantine.state = Zombie.State.ATTACK
		quarantine.blows = 2
		quarantine.attack_clock = 0.0
		quarantine.attack_landed = false
		quarantine._swing(0.01)
		_aim_at(quarantine.position + Vector3(0.0, 1.8, 0.0))
		await frames(6)
		check(quarantine.warning_ring.visible, "the heavy-strike warning is visible")
		await shot("45a-hospital-boss-warning", "staged")


func _metro_stage() -> void:
	game.to_menu()
	await wait_transition()
	game.menus.show_campaign()
	await frames(2)
	game.menus.stage_choices.buttons[6].pressed.emit()
	await frames(3)
	check(game.stage == 6 and game.menus.stage_choices.buttons[8].visible, "the metro map offers stages seven to nine")
	await shot("46-metro-map", "screen")
	game.start_match()
	await wait_transition()
	level = game.level
	check(level.stage == 6 and level.geometry.find_child("TunnelEnd", true, false) != null, "the metro scene is loaded")
	check(level.geometry.find_child("SandbagLine", true, false) != null and level.geometry.find_child("FiringPlatform", true, false) != null, "the metro gunner is behind the full sandbag line")
	check(level.geometry.find_child("MetalDoorHeader-1", true, false) != null and level.geometry.find_child("MetalDoorHeader1", true, false) != null, "the metro has metal doors on both sides")
	check(level.geometry.get_node_or_null("MetroEmergencyIndicators") != null and level.geometry.get_node_or_null("MetroWetFloor") != null, "the metro has emergency indicators and a wet floor")
	simulate(20.0)
	await frames(6)
	check(level.horde.spawned_total > 0, "the metro sends attackers")
	await shot("47-metro-attack", "play")
	# Advance only the decoration clock to put a vent puff in the screenshot.
	# This documents a staged event, not a complete real-time playthrough.
	level.geometry.call("start_station_events")
	level.geometry.call("step_station_events", 12.1)
	check(level.geometry.get("last_station_event") == "vent", "the station emits a harmless vent puff")
	_aim_at(Vector3(-19.0, 4.2, -68.0))
	await frames(2)
	await shot("47a-metro-vent", "staged")
	# Stage nine: start its actual final wave. The boss is moved into a clear
	# camera view for evidence; this picture is explicitly marked as staged.
	game.to_menu()
	await wait_transition()
	game.select_stage(8)
	game.start_match()
	await wait_transition()
	level = game.level
	level.director._start_wave(2)
	simulate(4.2)
	var tunnel: TunnelBrute = level.horde.boss as TunnelBrute
	check(tunnel != null, "stage nine final wave spawns the metro boss")
	if tunnel != null:
		tunnel.position = Vector3(0.0, 0.0, -40.0)
		tunnel.path = PackedVector3Array([tunnel.position, Vector3(0.0, 0.0, -20.0)])
		tunnel.path_index = 1
		tunnel.rush_left = 0.01
		simulate(0.1)
		_aim_at(tunnel.position + Vector3(0.0, 1.8, 0.0))
		await frames(6)
		check(tunnel.warning_ring.visible, "the rush warning is visible")
		await shot("48-metro-boss-warning", "staged")


func _later_districts() -> void:
	game.to_menu()
	await wait_transition()
	game.menus.show_campaign()
	await frames(2)
	game.menus.stage_choices.buttons[9].pressed.emit()
	await frames(2)
	check(game.stage == 9 and game.menus.stage_choices.buttons[11].visible, "industrial district offers stages ten to twelve")
	await shot("48-industrial-map", "screen")
	game.start_match()
	await wait_transition()
	level = game.level
	check(level.geometry.get_node_or_null("DistrictLandmarks3") != null, "industrial skyline loads")
	check(level.geometry.get_node_or_null("FactorySteel") != null and level.geometry.get_node_or_null("IndustrialPlatform") != null, "industrial yard and defensive platform load")
	await frames(5)
	await shot("49-industrial-stage", "play")
	var forklift: Node3D = level.geometry.get_node_or_null("IndustrialForklift") as Node3D
	var truck: Node3D = level.geometry.get_node_or_null("IndustrialBurntTruck") as Node3D
	check(forklift != null and truck != null and level.fire_nodes.size() == 2, "industrial vehicles and their existing fire effects load")
	if level.fire_nodes.size() == 2:
		check(level.fire_nodes[0].get_node_or_null("VehicleFlameAccent") != null and level.fire_nodes[1].get_node_or_null("VehicleFlameAccent") != null, "both burning vehicles have a readable flame accent")
	if forklift and truck:
		# These are the in-game gunner's views, with only the aim moved.
		_aim_at(forklift.position + Vector3(0.0, 1.7, 0.0))
		await frames(10)
		await shot("49b-industrial-forklift", "play")
		_aim_at(truck.position + Vector3(0.0, 1.8, 0.0))
		await frames(10)
		await shot("49c-industrial-burning-truck", "play")
	# Stage twelve's actual third wave; move its boss forward solely for a
	# staged visibility capture of the new warning, not a real-time playthrough.
	game.to_menu()
	await wait_transition()
	game.select_stage(11)
	game.start_match()
	await wait_transition()
	level = game.level
	level.director._start_wave(2)
	simulate(4.2)
	var foundry: FoundryBrute = level.horde.boss as FoundryBrute
	check(foundry != null, "stage twelve final wave spawns the foundry boss")
	if foundry != null:
		foundry.position = Vector3(0.0, 0.0, -35.0)
		foundry.path = PackedVector3Array([foundry.position, Vector3(0.0, 0.0, -20.0)])
		foundry.path_index = 1
		foundry.guard_left = 0.01
		foundry.tick(0.1)
		_aim_at(foundry.position + Vector3(0.0, 1.8, 0.0))
		await frames(5)
		check(foundry.warning_ring.visible, "the foundry guard warning is visible")
		await shot("49a-industrial-boss-warning", "staged")
	game.to_menu()
	await wait_transition()
	game.menus.show_campaign()
	await frames(2)
	game.menus.stage_choices.buttons[12].pressed.emit()
	await frames(2)
	check(game.stage == 12 and game.menus.stage_choices.buttons[14].visible, "bazaar district offers stages thirteen to fifteen")
	await shot("49d-bazaar-map", "screen")
	game.start_match()
	await wait_transition()
	level = game.level
	check(level.geometry.get_node_or_null("BazaarMasonry") != null and level.geometry.get_node_or_null("BazaarAwnings") != null, "bazaar arcades and stalls load")
	check(level.geometry.get_node_or_null("DistrictLandmarks4") != null, "bazaar domes load")
	await frames(5)
	await shot("49e-bazaar-stage", "play")
	check(level.geometry.get_node_or_null("BazaarRugs") != null and level.geometry.get_node_or_null("BazaarPottery") != null and level.geometry.get_node_or_null("BazaarMosaic") != null, "bazaar rugs, wares and tilework load")
	_aim_at(Vector3(-20.5, 3.6, -69.0))
	await frames(5)
	await shot("49h-bazaar-left-stall", "play")
	_aim_at(Vector3(20.5, 3.6, -69.0))
	await frames(5)
	await shot("49i-bazaar-right-stall", "play")
	level.defender.aim.set_aim(0.0, 0.0)
	simulate(20.0)
	await frames(5)
	check(level.horde.spawned_total > 0, "bazaar stage sends attackers")
	await shot("49f-bazaar-attack", "play")
	# Actual stage 15 wave, with the boss moved close for a staged HUD capture.
	game.to_menu()
	await wait_transition()
	game.select_stage(14)
	game.start_match()
	await wait_transition()
	level = game.level
	level.director._start_wave(2)
	simulate(4.2)
	var bazaar_boss: BazaarBrute = level.horde.boss as BazaarBrute
	check(bazaar_boss != null, "stage fifteen final wave spawns the market boss")
	if bazaar_boss != null:
		bazaar_boss.position = Vector3(0.0, 0.0, -35.0)
		bazaar_boss.state = Zombie.State.ATTACK
		bazaar_boss.fury_left = 0.01
		bazaar_boss.tick(0.1)
		_aim_at(bazaar_boss.position + Vector3(0.0, 1.8, 0.0))
		await frames(5)
		check(bazaar_boss.warning_ring.visible, "market boss warning is visible")
		await shot("49g-bazaar-boss-warning", "staged")
	game.to_menu()
	await wait_transition()
	game.menus.show_campaign()
	await frames(2)
	game.menus.stage_choices.buttons[15].pressed.emit()
	await frames(2)
	check(game.stage == 15 and game.menus.stage_choices.buttons[17].visible, "terminal district offers stages sixteen to eighteen")
	await shot("49j-terminal-map", "screen")
	game.start_match()
	await wait_transition()
	level = game.level
	check(level.geometry.get_node_or_null("TerminalCladding") != null and level.geometry.get_node_or_null("TerminalHallSign") != null, "terminal arrival hall loads")
	check(level.geometry.get_node_or_null("DistrictLandmarks5") != null, "terminal skyline loads")
	var west_bus: Node3D = level.geometry.get_node_or_null("WestBus") as Node3D
	var east_bus: Node3D = level.geometry.get_node_or_null("EastBus") as Node3D
	check(west_bus != null and east_bus != null, "both abandoned buses load")
	await frames(5)
	await shot("49k-terminal-stage", "play")
	if west_bus and east_bus:
		_aim_at(west_bus.position + Vector3(0, 2.6, 3.7))
		await frames(5)
		await shot("49l-terminal-west-bus", "play")
		_aim_at(east_bus.position + Vector3(0, 2.6, 3.7))
		await frames(5)
		await shot("49m-terminal-east-bus", "play")
		# Use the ordinary in-game sight for closer, explicitly staged checks.
		level.defender.set_zoom(true, true)
		_aim_at(west_bus.position + Vector3(0, 2.4, 3.9))
		await frames(5)
		await shot("49o-terminal-bus-detail", "staged")
		_aim_at(Vector3(-37.0, 25.0, -109.2))
		await frames(5)
		await shot("49p-terminal-poster-detail", "staged")
		level.defender.set_zoom(false, true)
	check(level.geometry.get_node_or_null("TerminalPosters") != null and level.geometry.get_node_or_null("TerminalSurfaceWear") != null, "terminal posters and weathering load")
	level.defender.aim.set_aim(0.0, 0.0)
	simulate(20.0)
	await frames(5)
	check(level.horde.spawned_total > 0, "terminal stage sends attackers")
	await shot("49n-terminal-attack", "play")
	# Stage the actual final-wave signaler near the camera to inspect both cues.
	game.to_menu()
	await wait_transition()
	game.select_stage(17)
	game.start_match()
	await wait_transition()
	level = game.level
	level.director._start_wave(2)
	simulate(4.2)
	var terminal_boss: TerminalBrute = level.horde.boss as TerminalBrute
	check(terminal_boss != null, "stage eighteen final wave spawns the terminal signaler")
	if terminal_boss != null:
		terminal_boss.position = Vector3(0.0, 0.0, -40.0)
		terminal_boss.path = PackedVector3Array([terminal_boss.position, Vector3(0.0, 0.0, -25.0)])
		terminal_boss.path_index = 1
		terminal_boss.signal_left = 0.01
		terminal_boss.tick(0.1)
		_aim_at(terminal_boss.position + Vector3(0.0, 1.8, 0.0))
		await frames(5)
		check(terminal_boss.warning_ring.visible and not terminal_boss.aura_ring.visible, "terminal warning precedes the signal")
		await shot("49q-terminal-boss-warning", "staged")
		terminal_boss.tick(TerminalBrute.WARNING_TIME + 0.01)
		await frames(5)
		check(terminal_boss.aura_ring.visible, "terminal active signal displays its radius")
		await shot("49r-terminal-boss-signal", "staged")
	game.to_menu()
	await wait_transition()
	game.select_stage(18)
	game.start_match()
	await wait_transition()
	level = game.level
	check(level.geometry.get_node_or_null("ResidentialFacades") != null and level.geometry.get_node_or_null("ResidentialBalconies") != null, "apartment buildings load for stage nineteen")
	check(level.geometry.get_node_or_null("ResidentialFoliage") != null and level.geometry.get_node_or_null("ResidentialCarA") != null, "residential trees and parked cars load")
	await frames(5)
	await shot("49s-residential-stage", "play")
	simulate(20.0)
	await frames(5)
	check(level.horde.spawned_total > 0, "residential wave sends attackers")
	await shot("49t-residential-attack", "play")
	# Final-wave boss staged near the camera to inspect its warning and HUD.
	game.to_menu()
	await wait_transition()
	game.select_stage(20)
	game.start_match()
	await wait_transition()
	level = game.level
	level.director._start_wave(2)
	simulate(4.2)
	var residential_boss: ResidentialBrute = level.horde.boss as ResidentialBrute
	check(residential_boss != null, "stage twenty-one final wave spawns the block breaker")
	if residential_boss != null:
		level.horde.find_place(residential_boss)
		check(residential_boss.slot != null, "residential boss can claim a defense slot")
		if residential_boss.slot != null:
			residential_boss.position = Vector3(7.0, 0.0, -32.0)
			residential_boss.state = Zombie.State.ATTACK
			residential_boss.shock_left = 0.01
			residential_boss.tick(0.1)
			_aim_at(residential_boss.position + Vector3(0.0, 1.8, 0.0))
			await frames(5)
			check(residential_boss.warning_ring.visible, "block breaker warns before its shockwave")
			await shot("49u-residential-boss-warning", "staged")
	game.to_menu()
	await wait_transition()
	game.select_stage(21)
	game.start_match()
	await wait_transition()
	level = game.level
	check(level.geometry.get_node_or_null("StadiumTerraces") != null and level.geometry.get_node_or_null("StadiumBlueSeats") != null, "stadium terraces and seats load")
	check(level.geometry.get_node_or_null("StadiumGoal") != null and level.geometry.get_node_or_null("StadiumScoreboard") != null, "stadium goal and scoreboard load")
	check(level.geometry.get_node_or_null("DistrictLandmarks7") != null, "stadium floodlight skyline loads")
	await frames(5)
	await shot("49v-stadium-stage", "play")
	level.defender.set_zoom(true, true)
	_aim_at(Vector3(0, 7.0, -145.0))
	await frames(5)
	await shot("49w-stadium-goal-detail", "staged")
	level.defender.set_zoom(false, true)
	level.defender.aim.set_aim(0.0, 0.0)
	simulate(20.0)
	await frames(5)
	check(level.horde.spawned_total > 0, "stadium wave sends attackers")
	await shot("49x-stadium-attack", "play")
	game.to_menu()
	await wait_transition()
	game.menus.show_campaign()
	await frames(2)
	game.menus.stage_choices.buttons[27].pressed.emit()
	game.menus.stage_choices.buttons[29].pressed.emit()
	await frames(2)
	check(game.stage == 29, "the thirtieth stage can be picked on the map")
	await shot("50-final-district-map", "screen")
	game.start_match()
	await wait_transition()
	level = game.level
	check(level.stage == 29 and level.geometry.get_node_or_null("DistrictLandmarks9") != null, "final district loads its skyline")
	simulate(20.0)
	await frames(5)
	check(level.horde.spawned_total > 0, "the final stage sends attackers")
	await shot("51-final-stage", "play")
	# A controlled close burst for inspecting the pooled blood and fragments.
	level.defender.aim.set_aim(0.0, -7.0)
	var impact := Vector3(0.0, 1.6, -24.0)
	level.effects.burst("gore", impact, Vector3.UP, 1.4)
	level.effects.burst("gore_chunk", impact, Vector3.UP, 1.4)
	level.effects.burst("blood_mist", impact, Vector3.UP, 1.4)
	await frames(2)
	await shot("52-gore-burst", "staged")


func _aim_at(point: Vector3) -> void:
	var wanted: Vector2 = level.defender.aim_for(point)
	level.defender.aim.set_aim(wanted.x, wanted.y)


## One of each kind side by side on the court, seen through a long lens, with
## the gun and the HUD out of the picture: the whole row, then each pair from
## closer. Not a view the player gets: it is here so the four models can be
## compared, and looked at, in the real renderer.
func _line_up() -> void:
	var eye: Vector3 = level.defender.eye_position()
	var places: Dictionary = {&"runner": 3.9, &"walker": 5.3, &"brute": 7.0, &"boss": 9.5}
	var row: Array[Zombie] = []
	level.horde.set_physics_process(false)
	for type_id: StringName in places:
		var zombie: Zombie = level.horde.spawn(type_id, "ring_right", "gate")
		zombie.position = Vector3(places[type_id], 0.0, -26.0)
		zombie.rotation.y = atan2(eye.x - zombie.position.x, eye.z - zombie.position.z)
		row.append(zombie)
	check(row.size() == 4 and level.horde.alive_count() == 4, "one of each kind stands on the court")
	var camera: Camera3D = level.defender.camera
	var lens: float = camera.fov
	level.defender.weapon.visible = false
	game.hud.visible = false
	# The gunner's own eye is held still for these pictures: his aim would put the field of view back every frame.
	level.defender.set_process(false)
	# [picture, the point looked at, field of view]: the whole row, then the two small ones and the two big ones from closer.
	var views: Array = [
		["17-the-four-kinds", Vector3(6.9, 1.75, -26.0), 12.5],
		["36-runner-and-walker-close", Vector3(4.6, 0.95, -26.0), 5.5],
		["37-brute-and-behemoth-close", Vector3(8.25, 1.8, -26.0), 9.5],
	]
	for view: Array in views:
		_aim_at(view[1])
		level.defender._apply_aim()
		camera.fov = view[2]
		await frames(10 if view == views[0] else 4)
		check(absf(camera.fov - float(view[2])) < 0.01, "the long lens is on for %s (a field of %.1f degrees)" % [view[0], camera.fov])
		await shot(view[0], "staged")
	# Force the realistic look for a repeatable close-up instead of relying on RNG.
	var city_zombie: Zombie = row[1]
	city_zombie._use_look(1)
	city_zombie._paint_look(1, RandomNumberGenerator.new())
	city_zombie._play("idle")
	_aim_at(Vector3(5.3, 0.95, -26.0))
	level.defender._apply_aim()
	camera.fov = 5.5
	await frames(10)
	check(city_zombie.body_mesh != null and city_zombie.anim.has_animation("idle"), "realistic city zombie is shown and animated")
	await shot("53-city-zombie-close", "staged")
	level.defender.set_process(true)
	camera.fov = lens
	level.defender.weapon.visible = true
	game.hud.visible = true
	for zombie: Zombie in row:
		zombie.kill()
	level.horde.set_physics_process(true)
	# Long enough for the bodies to be cleared away.
	simulate(16.0)
	check(level.horde.alive_count() == 0 and level.horde.boss == null, "the court is empty again")


func _run() -> void:
	if DisplayServer.get_name() == "headless":
		# Without a display the window is a 64-pixel square; give the canvas the 16:9 shape it has in the rendered run.
		get_window().size = Vector2i(1440, 810)
	await frames(8)
	var canvas: Vector2 = get_viewport().get_visible_rect().size
	check(canvas.is_equal_approx(Vector2(1440.0, 810.0)), "the canvas is 1440 x 810 on a 16:9 screen (%s)" % str(canvas))
	check(game.menus.screen == "main", "the game opens on the main menu")
	# Reopen the same startup screen for an inspectable capture at a known progress.
	game.menus.show_loading(true)
	game.menus.set_loading_progress(0.55)
	await frames(3)
	_check_menu("startup loading", Vector2.ZERO)
	await shot("00-startup-loading", "screen")
	game.menus.show_main()
	await frames(3)
	await shot("01-menu-fa", "screen")
	game.menus.show_campaign()
	await frames(4)
	game.menus.stage_choices.buttons[0].pressed.emit()
	await frames(2)
	check(game.menus.screen == "campaign" and game.menus.stage_choices != null, "the campaign map offers stage choices")
	await shot("41-campaign-map", "screen")
	game.menus.show_arsenal()
	await frames(2)
	game.menus.show_equipment()
	await frames(3)
	await shot("42-equipment-selection-fa", "screen")
	for id: String in ["twin_hmg", "rpg_launcher", "frag_grenade"]:
		game.menus.show_equipment()
		await frames(2)
		game.menus.equipment_choices.buttons[Profile.EQUIPMENT.find(id)].pressed.emit()
		await frames(4)
		check(game.menus.upgrade_photo.texture != null and game.menus.upgrade_photo.texture.resource_path == Menus.upgrade_photo_path(id), "workshop shows " + id)
		await shot("42-equipment-" + id, "screen")
	game.menus.show_main()
	await frames(2)
	Profile.set_setting("language", "en")
	await frames(3)
	await shot("02-menu-en", "screen")
	game.menus.show_settings("main")
	await frames(3)
	await shot("03-settings-en", "screen")
	Profile.set_setting("language", "fa")
	await frames(3)
	await shot("04-settings-fa", "screen")
	game.menus.show_main()
	await frames(2)

	game.start_match()
	await wait_transition()
	level = game.level
	check(level != null and level.running, "a match is running after DEFEND")
	check(game.hud.active, "the HUD is active in play")
	await shot("05-match-start")

	# First wave arriving through the court mouth.
	simulate(24.0)
	await frames(8)
	notes["alive_at_24s"] = level.horde.alive_count()
	check(level.horde.alive_count() > 0, "zombies are on the field after 24 s")
	await shot("06-wave-arrives")
	await _sight()

	# Swing to the gate and fire through the real touch path.
	level.defender.aim.set_aim(40.0, -8.5)
	simulate(14.0)
	# The first of them reach the gate between half a minute and three quarters, depending on the routes drawn.
	var extra: int = 0
	while level.horde.attackers("gate") < 2 and extra < 40:
		simulate(1.0)
		extra += 1
	await frames(6)
	notes["gate_attackers"] = level.horde.attackers("gate")
	await shot("07-gate-under-attack")
	# Lay the sight on one of the attackers and hold FIRE: the whole chain from
	# thumb to kill (touch router, gun, convergence, pooled round, hit volume).
	var victim: Zombie = _nearest_attacker("gate")
	if victim != null:
		_aim_at(victim.position + Vector3(0.0, 1.15, 0.0))
	await frames(3)
	var fired_before: int = level.stats.shots
	var gun: TwinHmg = level.defender.weapon as TwinHmg
	game.hud.touch_down(0, game.hud.fire_button.center())
	for index: int in 14:
		await get_tree().physics_frame
	await _next_round(gun)
	await shot("08-gate-firing")
	check(gun.flashes[0].visible or gun.flashes[1].visible, "a muzzle flash is on screen while the gun fires")
	check(gun.casings.ejected > 0, "the gun throws its brass")
	for index: int in 40:
		await get_tree().physics_frame
	game.hud.touch_up(0)
	notes["shots"] = level.stats.shots - fired_before
	notes["hits"] = level.stats.hits
	notes["kills"] = level.stats.kills
	check(level.stats.shots > fired_before, "holding FIRE shoots")
	check(victim != null, "a zombie reached the gate to be shot at")
	check(level.stats.hits > 0, "rounds aimed at a zombie hit it")
	check(level.stats.kills > 0, "sustained fire on a zombie kills it")
	await frames(4)

	# The launcher: taken up from its card, then one rocket into the crowd at the gate.
	simulate(5.0)
	game.hud.touch_down(1, game.hud.weapon_slots[1].center())
	game.hud.touch_up(1)
	var waited_frames: int = 0
	while not level.defender.weapon.is_ready() and waited_frames < 300:
		await get_tree().physics_frame
		waited_frames += 1
	check(level.defender.weapon_index == 1 and level.defender.weapon.is_ready(), "the launcher comes up from its card")
	victim = _nearest_attacker("gate")
	_aim_at(victim.position + Vector3(0.0, 0.9, 0.0) if victim != null else level.layout.gate_center + Vector3(-1.2, -1.2, 0.0))
	await frames(4)
	await shot("09-rpg-shouldered")
	var kills_before: int = level.stats.kills
	game.hud.touch_down(0, game.hud.fire_button.center())
	waited_frames = 0
	while level.rockets.launched < 1 and waited_frames < 120:
		await get_tree().physics_frame
		waited_frames += 1
	game.hud.touch_up(0)
	check(level.rockets.launched == 1, "FIRE launches one rocket")
	# The flight lasts a third of a second; slow the clock so the software renderer can catch the round in the air.
	Engine.time_scale = 0.1
	await _physics_frames(9)
	check(level.rockets.active_count == 1, "the rocket is in flight")
	await shot("10-rocket-away", "slowed")
	Engine.time_scale = 1.0
	waited_frames = 0
	while level.explosions.detonations < 1 and waited_frames < 600:
		await get_tree().physics_frame
		waited_frames += 1
	await shot("11-rocket-blast")
	check(level.explosions.detonations >= 1, "the rocket bursts")
	check(level.stats.kills > kills_before, "the rocket kills in the crowd at the gate")
	notes["rocket_kills"] = level.stats.kills - kills_before
	await frames(3)

	# Back behind the machine gun, and a grenade for the patched breach on the left arm.
	game.hud.touch_down(1, game.hud.weapon_slots[0].center())
	game.hud.touch_up(1)
	simulate(6.0)
	victim = _nearest_attacker("wall")
	_aim_at(victim.position if victim != null else level.layout.patch_center + Vector3(1.5, -1.8, 0.0))
	await frames(6)
	var thrown_before: int = level.grenades.thrown
	kills_before = level.stats.kills
	game.hud.touch_down(2, game.hud.grenade_button.center())
	game.hud.touch_up(2)
	check(level.grenades.thrown == thrown_before + 1, "the grenade button throws a grenade")
	waited_frames = 0
	while level.grenades.detonated < 1 and waited_frames < 900:
		await get_tree().physics_frame
		waited_frames += 1
	await shot("12-grenade-blast")
	check(level.grenades.detonated >= 1, "the grenade goes off")
	notes["grenade_kills"] = level.stats.kills - kills_before
	notes["blast_kills"] = level.stats.blast_kills
	check(level.defender.weapon_index == 0, "the machine gun is back in hand")
	# Half a second on: the fire is out, the smoke is rising and the ground is marked.
	waited_frames = 0
	while level.explosions.burning() > 0 and waited_frames < 300:
		await get_tree().physics_frame
		waited_frames += 1
	await shot("13-grenade-aftermath")
	await frames(2)


	# The patched breach on the left arm.
	level.defender.aim.set_aim(-33.0, -7.0)
	simulate(8.0)
	await frames(8)
	await shot("14-wall-patch")
	notes["render"] = Graphics.snapshot()

	# Looking down the avenue.
	level.defender.aim.set_aim(0.0, -2.5)
	await frames(6)
	await shot("15-avenue")

	game.pause()
	await frames(3)
	check(get_tree().paused, "pause stops the tree")
	await shot("16-pause", "screen")
	game.resume()
	await frames(2)

	# The tougher kinds. Staged, so the pictures do not depend on playing eight
	# waves under a software renderer: the waves stop and whoever is left is put down.
	level.director.stop()
	for zombie: Zombie in level.horde.active.duplicate():
		if zombie.alive:
			zombie.kill()
	simulate(8.0)
	await _line_up()

	# Then the boss is sent at the gate with two brutes and a pack of runners.
	# The gate is put back to full strength, so the scene does not depend on how the first wave went.
	check(not level.defense.gate_destroyed, "the gate has stood through the first wave")
	level.defense.gate_health = level.defense.data.gate_max_health
	Events.gate_damaged.emit(0.0, level.defense.gate_health, level.defense.data.gate_max_health)
	var boss: Zombie = level.horde.spawn(&"boss", "ring_right", "gate")
	check(boss != null and level.horde.boss == boss, "the boss takes the field")
	# Brutes walk faster than the boss: they set out late enough to reach the gate just behind it.
	var brute_speed: float = (level.horde.types[&"brute"] as ZombieData).speed
	var way: float = 0.0
	for index: int in range(1, boss.path.size()):
		way += boss.path[index - 1].distance_to(boss.path[index])
	var head_start: float = way * (1.0 - boss.speed / brute_speed) + 4.0
	var brutes: Array[Zombie] = []
	var waited: float = 0.0
	while waited < 200.0 and boss.position.z < -41.0 and not level.defense.gate_destroyed:
		simulate(0.5)
		waited += 0.5
		if brutes.is_empty() and waited * boss.speed >= head_start:
			brutes.append(level.horde.spawn(&"brute", "ring_right", "gate"))
			brutes.append(level.horde.spawn(&"brute", "ring_right", "gate"))
	_aim_at(boss.position + Vector3(0.0, 1.8, 0.0))
	await frames(8)
	check(game.hud.boss_meter.visible, "the HUD shows the boss's health")
	await shot("18-boss-in-the-court", "staged")
	var pack: bool = false
	var gathered: bool = false
	while waited < 320.0 and not gathered and not level.defense.gate_destroyed:
		simulate(0.5)
		waited += 0.5
		# Runners cover the same ground in a quarter of the time: they are let loose when the boss is nearly there.
		if not pack and boss.position.distance_to(level.layout.gate_center) < 15.0:
			pack = true
			for index: int in 5:
				level.horde.spawn(&"runner", "ring_right", "gate")
		gathered = boss.state == Zombie.State.ATTACK and brutes.size() == 2 \
			and brutes[0].state == Zombie.State.ATTACK and brutes[1].state == Zombie.State.ATTACK
	check(boss.state == Zombie.State.ATTACK and boss.slot != null and boss.slot.line == "gate", "the boss reaches the gate and strikes it")
	check(boss.slot != null and boss.slot.members.size() == 3 and absf(boss.position.z - level.layout.gate_center.z) < 1.1,
		"it holds the three middle places of the gate")
	var flanking: int = 0
	for brute: Zombie in brutes:
		if brute.state == Zombie.State.ATTACK and brute.slot != null and brute.slot.line == "gate" and brute.slot.members.size() == 2:
			flanking += 1
	check(flanking == 2, "a brute strikes the gate on either side of it")
	check(not level.defense.gate_destroyed, "the gate is still standing when they have gathered")
	notes["boss_reached_gate_after_s"] = waited
	notes["attackers_with_boss"] = level.horde.attackers("gate")
	notes["gate_left_with_boss"] = snappedf(level.defense.gate_fraction(), 0.01)
	simulate(1.0)
	_aim_at(boss.position + Vector3(0.0, 1.6, 0.0))
	await frames(8)
	await shot("19-boss-at-the-gate", "staged")

	# Let them through: the gate falls, then the wall.
	level.defender.aim.set_aim(40.0, -8.5)
	waited = 0.0
	while not level.defense.gate_destroyed and waited < 400.0:
		simulate(1.0)
		waited += 1.0
	check(level.defense.gate_destroyed, "the gate falls when left alone")
	notes["gate_fell_after_s"] = waited
	await frames(40)
	await shot("20-gate-down", "staged")
	waited = 0.0
	while not level.over and waited < 400.0:
		simulate(1.0)
		waited += 1.0
		# Everyone who was at the gate is through and the wall still stands: the next lot comes down the street.
		if level.horde.alive_count() == 0 and not level.over:
			for index: int in 6:
				level.horde.spawn(&"brute" if index < 2 else &"walker", "ring_right", "gate")
	check(level.defense.breached, "the wall is breached when left alone")
	notes["wall_fell_after_s"] = waited
	level.defender.aim.set_aim(-33.0, -7.0)
	# The patch takes a moment to come down, and a few seconds later the result screen covers the view.
	var guard: int = 0
	while game.mode != 3 and guard < 12:
		await frames(1)
		guard += 1
	check(game.mode != 3, "the breach is in view before the result screen covers it")
	await get_tree().create_timer(1.2, false, false, true).timeout
	check(level.horde.alive_count() > 0, "attackers remain visible during the final breach")
	await shot("21-wall-breached", "staged")
	guard = 0
	while game.mode != 3 and guard < 1500:
		await frames(1)
		guard += 1
	check(game.mode == 3, "the result screen follows the breach")
	await frames(4)
	check(game.menus.screen == "result" and not game.menus.result_victory, "it reports a defeat")
	notes["defeat_time_s"] = snappedf(float(game.menus.result_stats.get("time", 0.0)), 0.1)
	await shot("22-defeat", "staged")
	# The last stage won: the siege is over.
	var preview: Dictionary = _victory_figures(Campaign.count() - 1)
	notes["victory_preview"] = preview
	game.menus.show_result(true, preview, true)
	await frames(3)
	check(not game.menus.result_onward, "after the last stage there is nothing to go on to")
	_check_menu("victory_preview", Vector2.ZERO)
	await get_tree().create_timer(1.3).timeout
	await shot("23-victory-preview", "preview")
	# An earlier stage won: the result screen leads on to the next.
	var held: Dictionary = _victory_figures(0)
	notes["stage_held_preview"] = held
	game.menus.show_result(true, held, true, true)
	await frames(3)
	check(game.menus.result_onward, "after an earlier stage the result screen offers the next")
	_check_menu("stage_held_preview", Vector2.ZERO)
	await get_tree().create_timer(1.3).timeout
	await shot("33-stage-held-preview", "preview")
	game.to_menu()
	await wait_transition()
	check(game.menus.screen == "main", "MAIN MENU returns to the title")

	await _other_screens()
	await _peak_load()
	await _six_barrels()
	await _weapon_visual_review()
	await _second_stage()
	await _hospital_stage()
	await _metro_stage()
	await _later_districts()

	var render: Dictionary = Graphics.snapshot()
	check(String(render.tier) == PICTURE_TIER and is_equal_approx(float(render.scale), float(Graphics.PROFILES[PICTURE_TIER].scale)),
		"every picture was taken on the %s tier at its own resolution (%s at %.2f)" % [PICTURE_TIER, render.tier, render.scale])
	notes["pictures"] = {"tier": PICTURE_TIER, "render_scale": float(Graphics.PROFILES[PICTURE_TIER].scale),
		"why": "the tier a phone starts on; the frame-time governor is off for the run"}

	var by_kind: Dictionary = {}
	for kind: String in KINDS:
		by_kind[kind] = []
	for file_name: String in shots:
		(by_kind[kinds[file_name]] as Array).append(file_name)
	var report: Dictionary = {
		"passed": failures.is_empty(), "checks": checks, "failures": failures, "screenshots": shots, "kinds": by_kind, "notes": notes,
		"kinds_explained": {
			"screen": "a menu of the real game, opened by the driver",
			"play": "the real game; between pictures the siege is advanced without drawing",
			"slowed": "the real game with the clock slowed for the capture",
			"staged": "zombies or damage placed by the driver; what follows is the game's own doing",
			"preview": "a screen shown with figures the driver made up",
		},
		# The same pictures under the four headings a reader asks about. A staged scene shows that something
		# can happen and how it looks; it is not proof that a whole match was played to that point.
		"evidence": {
			"actual_captures_of_the_running_game": by_kind["screen"] + by_kind["play"] + by_kind["slowed"],
			"manually_staged_scenes": by_kind["staged"],
			"static_previews_with_made_up_figures": by_kind["preview"],
			"simulated_conditions": {
				"screen_shape_and_camera_cutout": shots.filter(func(file_name: String) -> bool: return file_name.contains("phone") or file_name.contains("tablet")),
				"clock_slowed_for_the_capture": by_kind["slowed"],
				"between_pictures": "the siege is advanced by calling the game's own update functions, without drawing",
			},
			"not_shown_anywhere": "a whole stage played to victory under rendering; an Android device",
		},
		"renderer": RenderingServer.get_current_rendering_method(), "engine": Engine.get_version_info().string,
		"scope": "Software-rendered desktop run of the real game; not an Android device run",
	}
	var file := FileAccess.open(OUT + "smoke-report.json", FileAccess.WRITE)
	if file:
		file.store_string(JSON.stringify(report, "  ") + "\n")
		file.close()
	print("LASTWALL_SMOKE_REPORT " + JSON.stringify(report))
	get_tree().quit(0 if failures.is_empty() else 1)
