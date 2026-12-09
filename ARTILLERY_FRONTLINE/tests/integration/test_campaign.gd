extends RefCounted
## The siege as the player meets it: three short stages, each opened by winning
## the one before, chosen in the armory after PLAY and fought one at a time.


func _button(menus: Menus, text: String) -> Button:
	var pending: Array[Node] = [menus.holder]
	while not pending.is_empty():
		var node: Node = pending.pop_back()
		for child: Node in node.get_children():
			pending.append(child)
		var button := node as Button
		if button != null and button.is_visible_in_tree() and button.text == text:
			return button
	return null


## PLAY on the title opens the armory; DEPLOY there starts the match.
func _open_armory(menus: Menus) -> void:
	if menus.screen != "arsenal":
		menus.show_arsenal()


func _begin(menus: Menus) -> void:
	_open_armory(menus)
	if menus.play_button != null:
		menus.play_button.pressed.emit()


func _has_text(menus: Menus, text: String) -> bool:
	var pending: Array[Node] = [menus.holder]
	while not pending.is_empty():
		var node: Node = pending.pop_back()
		for child: Node in node.get_children():
			pending.append(child)
		var label := node as Label
		if label != null and label.is_visible_in_tree() and label.text.contains(text):
			return true
	return false


## Ends the match in progress as the level itself would, having reached `wave` of its stage.
func _end(game: Node, victory: bool, wave: int) -> void:
	var level: CityLevel = game.level
	level.director.stop()
	level.over = true
	level.stats.wave = wave
	level.stats.waves_cleared = wave if victory else wave - 1
	level.stats.kills = 10 * wave
	level._finish(victory)


func run(t: TestContext) -> void:
	Profile.persist = false
	Profile.reset()
	Profile.set_setting("language", "en")
	var root: Window = t.tree.root
	var old_size: Vector2i = root.size
	var game: Node = (load("res://scenes/main.tscn") as PackedScene).instantiate()
	root.add_child(game)
	await t.frames(3)
	root.size = Vector2i(1440, 810)
	await t.frames(2)
	var menus: Menus = game.menus
	var hud: Hud = game.hud
	var stages: int = Campaign.count()
	t.equal(stages, 30, "ten districts each include three stages")

	# The tactical map exposes the same stage progression as the armory.
	menus.show_campaign()
	await t.frames(2)
	t.check(menus.tactical_route != null and menus.region_labels.size() == 10, "one tactical route is ready on entry")
	menus.stage_choices.buttons[0].pressed.emit()
	t.check(menus.stage_choices.buttons[0].visible and menus.stage_choices.buttons[29].visible, "all checkpoints stay visible")
	t.check(menus.screen == "campaign" and menus.stage_choices.buttons.size() == stages, "the map offers the real campaign stages")
	for index: int in stages:
		t.check(menus.stage_choices.buttons[index].visible, "checkpoint %d is visible" % (index + 1))
		if index > 0:
			var distance: float = MenuWidgets.TacticalRoute.point(index).distance_to(MenuWidgets.TacticalRoute.point(index - 1))
			t.check(distance < 0.17, "consecutive checkpoints share a continuous route")
	t.check(Loc.t("choose_stage") != "choose_stage", "the map heading is localized")
	t.check(not menus.stage_choices.is_locked(1) and not menus.stage_choices.is_locked(2), "all stages are open on the map")
	menus.stage_choices.buttons[3].pressed.emit()
	t.check(game.stage == 3 and menus.stage_choices.buttons[3].visible and menus.stage_choices.buttons[5].visible and menus.stage_choices.buttons[0].visible, "hospital selection preserves the entire route")
	menus.stage_choices.buttons[6].pressed.emit()
	t.check(game.stage == 6 and menus.stage_choices.buttons[6].visible and menus.stage_choices.buttons[8].visible and menus.stage_choices.buttons[3].visible, "metro selection preserves the entire route")
	menus.stage_choices.buttons[0].pressed.emit()
	t.check(game.stage == 0 and menus.stage_choices.buttons[3].visible, "city selection preserves the entire route")
	menus.stage_choices._choose(1)
	t.equal(game.stage, 1, "the map selects any stage")
	Profile.data.stats.stages_cleared = 1
	menus.show_campaign()
	await t.frames(2)
	menus.stage_choices.buttons[0].pressed.emit()
	menus.stage_choices.buttons[1].pressed.emit()
	t.equal(game.stage, 1, "the map selects an unlocked stage")
	t.equal(menus.stage_brief.text, Menus.stage_brief_for(1), "the mission brief follows the selected stage")
	# All ten region pins are available on the same map, not hidden behind pages.
	t.equal(menus.region_labels.size(), 10, "all ten districts are on the map")
	menus.stage_choices._choose(0)
	for district: int in 10:
		menus.stage_choices.buttons[district * 3].pressed.emit()
		t.equal(game.stage, district * 3, "district %d chooses its first mission" % district)
		t.check(menus.stage_choices.buttons[district * 3 + 2].visible, "district %d exposes three mission pins" % district)
	menus.stage_choices.buttons[29].pressed.emit()
	t.equal(game.stage, 29, "the thirtieth stage can be selected")
	menus.show_campaign()
	t.check(menus.tactical_route.selected == 29 and menus.stage_choices.buttons[0].visible, "returning keeps the selected checkpoint on one map")
	Profile.data.stats.stages_cleared = 0
	game.select_stage(0)
	t.check(game.go_back() and menus.screen == "main", "back leaves the map for the title")
	# A new player: PLAY opens the armory, where one stage is open and the others wait under a padlock.
	t.check(menus.screen == "main" and menus.play_button != null and menus.gun_choices == null, "the title offers PLAY, not the guns")
	menus.play_button.pressed.emit()
	await t.frames(2)
	t.check(menus.screen == "campaign", "PLAY opens the map")
	menus.stage_choices.buttons[0].pressed.emit()
	menus.stage_choices.buttons[0].pressed.emit()
	menus.show_arsenal()
	await t.frames(2)
	t.check(menus.screen == "arsenal" and menus.stage_choices != null, "map proceeds to weapon selection")
	t.equal(menus.stage_choices.buttons.size(), stages, "one choice for each")
	t.equal(game.stage, 0, "a new player starts at the first")
	t.equal(menus.stage_choices.selected, 0, "which is the one lit")
	t.check(not menus.stage_choices.is_locked(0) and not menus.stage_choices.is_locked(1) and not menus.stage_choices.is_locked(2), "all three stages are available")
	t.check(not menus.stage_choices.buttons[1].disabled and not menus.stage_choices.buttons[2].disabled, "and can be selected")
	var first: WaveSet = Campaign.waves(0)
	t.equal(first.waves.size(), 3, "the first stage has three waves")
	t.equal(menus.stage_brief.text, Loc.t("stage_brief", [1, first.waves.size(), first.total_zombies()]), "the armory says what the lit stage holds: its waves and its zombies")
	menus.stage_choices._choose(1)
	t.check(menus.stage_choices.selected == 1 and game.stage == 1, "a tap selects the second stage")
	t.check(not game.select_stage(-1) and not game.select_stage(stages), "the game refuses invalid stages")
	menus.stage_choices._choose(0)

	# Exercise the real endless-mode entry point before the campaign.
	Profile.reset()
	Profile.set_setting("language", "en")
	menus.show_main()
	var survival_button: Button = _button(menus, Loc.t("survival"))
	t.check(survival_button != null, "survival has a real menu action")
	if survival_button != null:
		survival_button.pressed.emit()
		await t.frames(5)
		t.check(game.mode == game.Mode.PLAYING and game.level.survival and game.level.director.wave_count() == 0, "survival starts a separate endless match")
		var endless: WaveDirector = game.level.director
		endless._start_wave(4)
		endless.queue.clear()
		endless._wave_cleared()
		t.check(endless.phase == WaveDirector.Phase.INTERMISSION and endless.index == 4, "survival continues after its fifth wave")
		var checkpoint: Dictionary = Profile.pending_match()
		t.equal(int(checkpoint.get("next_wave", -1)), 5, "survival checkpoints the next wave")
		game.to_menu()
		await t.frames(5)
		game.continue_checkpoint()
		await t.frames(5)
		t.check(game.level.survival and game.level.director.index == 4, "continue restores the saved wave boundary")
		t.equal(game.level.stats.waves_cleared, 5, "continue restores cleared waves")
		_end(game, false, 6)
		await t.frames(2)
		t.equal(int(Profile.data.stats.survival_best_wave), 5, "survival result stores its own record")
		t.check(Profile.pending_match().is_empty(), "a settled match clears its checkpoint")
		t.equal(int(Profile.data.stats.stages_cleared), 0, "survival leaves campaign progress unchanged")
		game.to_menu()
		await t.frames(5)
		t.check(not game.survival and menus.screen == "main", "return to campaign menu clears survival mode")
	Profile.reset()
	Profile.set_setting("language", "en")
	game.select_stage(0)
	menus.show_arsenal()

	# The first stage.
	_begin(menus)
	await t.frames(4)
	var level: CityLevel = game.level
	t.check(game.mode == game.Mode.PLAYING and level.running, "DEPLOY starts the match")
	t.check(level.stage == 0 and level.wave_set == first, "on the waves of the first stage")
	t.equal(level.director.wave_count(), 3, "three of them")
	t.equal(level.stats.waves_total, 3, "the match is counted against those three")
	t.equal(level.stats.waves_before, 0, "with none of the siege behind it")
	t.equal(hud.wave_total, 3, "the HUD counts three waves")
	hud._on_wave_started(0, 3)
	t.equal(hud.banner.text, Loc.t("stage_wave", [1, 1]), "the banner of the first wave names the stage")
	hud._on_wave_started(1, 3)
	t.equal(hud.banner.text, Loc.t("wave_incoming", [2]), "the later ones only their wave")
	t.equal(hud.wave_label.text, Loc.t("wave", [2, 3]), "the wave plate counts within the stage")
	t.equal(int(game.match_status().stage), 1, "the pause screen is told which stage this is")
	game.pause()
	await t.frames(2)
	t.check(_has_text(menus, Loc.t("stage_n", [1])), "and says so")
	game.resume()
	await t.frames(2)

	# Losing it opens nothing.
	_end(game, false, 2)
	await t.frames(2)
	t.check(game.mode == game.Mode.RESULT and menus.screen == "result" and not menus.result_victory, "a lost stage ends on the defeat screen")
	t.check(_has_text(menus, Loc.t("defeat_title")) and _has_text(menus, Loc.t("fell_in_wave", [1, 2])), "which says in which stage and wave the wall fell")
	t.check(_button(menus, Loc.t("next_stage")) == null and not game.won_onward, "and offers no next stage")
	t.equal(int(Profile.data.stats.stages_cleared), 0, "nothing is opened by it")
	t.equal(int(Profile.data.stats.best_wave), 2, "the wave reached is kept")
	_button(menus, Loc.t("restart")).pressed.emit()
	await t.frames(4)
	t.check(game.mode == game.Mode.PLAYING and game.level.stage == 0 and game.level.stats.wave == 0, "AGAIN starts the same stage from its first wave")

	# Winning it opens the second, and the result screen leads straight on.
	_end(game, true, 3)
	await t.frames(2)
	t.check(menus.result_victory and menus.result_onward and game.won_onward, "a stage that is won, with another after it, is not the end of the siege")
	t.check(_has_text(menus, Loc.t("stage_won_title", [1])) and not _has_text(menus, Loc.t("victory_title")), "the result screen says the stage was held, and keeps the last word for the last stage")
	t.check(_has_text(menus, "3 / 3"), "all three of its waves are counted as held")
	t.equal(int(Profile.data.stats.stages_cleared), 1, "the second stage is open from now on")
	var onward: Button = _button(menus, Loc.t("next_stage"))
	t.check(onward != null and onward.size.y >= UITheme.TOUCH - 0.5, "NEXT STAGE is offered, a full touch target high")
	t.check(_button(menus, Loc.t("restart")) != null and _button(menus, Loc.t("main_menu")) != null, "beside AGAIN and MAIN MENU")
	onward.pressed.emit()
	await t.frames(5)
	t.check(game.mode == game.Mode.MENU and menus.screen == "campaign" and game.stage == 1, "victory advances the selected checkpoint on the tactical map")
	t.check(menus.tactical_route != null and menus.tactical_route.cleared == 1 and menus.tactical_route.selected == 1, "the route reflects the secured stage and new objective")
	_begin(menus)
	await t.frames(4)
	level = game.level
	t.check(game.mode == game.Mode.PLAYING and game.stage == 1 and level.stage == 1, "it starts the second stage")
	t.check(level.wave_set == Campaign.waves(1) and level.director.wave_count() == Campaign.waves(1).waves.size(), "on its own waves")
	t.equal(level.stats.waves_before, 3, "which come after the three already fought")
	t.check(is_equal_approx(level.defense.wall_fraction(), 1.0) and is_equal_approx(level.defense.gate_fraction(), 1.0), "every stage begins on a whole wall and gate")
	var launcher: Weapon = level.defender.weapons[1]
	t.check(launcher.state.ammo == launcher.data.magazine_size and launcher.state.reserve == launcher.data.reserve, "with the rockets a match starts with")
	t.equal(level.defender.grenade_count, mini(level.defender.grenade_data.carried, level.defender.grenade_data.capacity), "and its grenades")
	hud._on_wave_started(0, level.director.wave_count())
	t.equal(hud.banner.text, Loc.t("stage_wave", [2, 1]), "its first banner names the second stage")
	# The zombies of a later stage carry the hardening of the waves before it.
	var later: WaveSet = Campaign.waves(1)
	t.equal(later.waves_before, 3, "the second stage knows three waves lie behind it")
	t.check(later.health_scale(0) > first.health_scale(0), "so its first wave is tougher than the first wave of the siege (%.2f against %.2f)" % [later.health_scale(0), first.health_scale(0)])

	# Falling in the second stage: the record counts waves of the whole siege.
	_end(game, false, 2)
	await t.frames(2)
	t.check(_has_text(menus, Loc.t("fell_in_wave", [2, 2])), "the defeat screen names stage 2, wave 2")
	t.equal(int(Profile.data.stats.best_wave), 5, "that is the fifth wave of the siege, and the record says so")
	t.check(menus.result_record, "it is further than this player had been, and is marked as a record")
	t.equal(int(Profile.data.stats.stages_cleared), 1, "the third stage stays shut")
	_button(menus, Loc.t("main_menu")).pressed.emit()
	await t.frames(5)
	t.check(game.mode == game.Mode.MENU and menus.screen == "main", "MAIN MENU goes back to the title")
	t.check(_has_text(menus, Loc.t("best_run", [2, 2])), "the record is written as a stage and a wave")
	t.equal(game.level.stage, 1, "the street behind the menu is laid for that stage")
	_open_armory(menus)
	await t.frames(2)
	t.equal(menus.stage_choices.selected, 1, "where the stage just fought is still the one lit")
	t.check(not menus.stage_choices.is_locked(0) and not menus.stage_choices.is_locked(1) and not menus.stage_choices.is_locked(2), "the first two are open, the third locked")

	# An earlier stage can be played again.
	menus.stage_choices.buttons[0].pressed.emit()
	await t.frames(2)
	t.check(game.stage == 0 and menus.stage == 0 and menus.stage_choices.selected == 0, "a tap on an open stage picks it")
	t.equal(menus.stage_brief.text, Loc.t("stage_brief", [1, first.waves.size(), first.total_zombies()]), "and the line above the choices describes it")
	menus.show_settings("arsenal")
	await t.frames(2)
	menus.show_arsenal()
	await t.frames(2)
	t.equal(menus.stage_choices.selected, 0, "the choice survives a visit to the settings")
	Profile.set_setting("language", "fa")
	await t.frames(2)
	t.check(menus.stage_choices.selected == 0 and menus.stage_brief.text == Loc.t("stage_brief", [1, first.waves.size(), first.total_zombies()]), "and a change of language")
	Profile.set_setting("language", "en")
	await t.frames(2)
	_begin(menus)
	await t.frames(4)
	t.check(game.level.stage == 0 and game.level.director.wave_count() == 3, "DEPLOY starts the stage that was picked")
	_end(game, true, 3)
	await t.frames(2)
	t.equal(int(Profile.data.stats.stages_cleared), 1, "winning an old stage again opens nothing new")
	t.equal(int(Profile.data.stats.best_wave), 5, "and does not lower the record")
	t.check(not menus.result_record, "nor is it one")
	t.check(menus.result_onward and _button(menus, Loc.t("next_stage")) != null, "but it still leads on to the stage after it")

	# Leaving a won stage by MAIN MENU: the title offers the next one.
	_button(menus, Loc.t("main_menu")).pressed.emit()
	await t.frames(5)
	_open_armory(menus)
	await t.frames(2)
	t.check(game.stage == 1 and menus.stage_choices.selected == 1, "back in the armory after a won stage, the next one is lit")

	# The second stage won, then the third: the siege is over.
	_begin(menus)
	await t.frames(4)
	_end(game, true, Campaign.waves(1).waves.size())
	await t.frames(2)
	t.equal(int(Profile.data.stats.stages_cleared), 2, "winning the second stage opens the third")
	_button(menus, Loc.t("next_stage")).pressed.emit()
	await t.frames(5)
	t.check(menus.screen == "campaign", "next mission opens the tactical route")
	_begin(menus)
	await t.frames(4)
	level = game.level
	var last: WaveSet = Campaign.waves(2)
	t.check(level.stage == 2 and level.wave_set == last, "the third stage is the last")
	t.equal(level.director.wave_count(), 3, "the third city stage also has three waves")
	t.equal(level.stats.waves_before, 6, "the first six waves are counted")
	var bosses: int = 0
	for wave: WaveData in last.waves:
		bosses += wave.count_of(&"boss")
	t.equal(bosses, 1, "the boss waits in it")
	_end(game, true, last.waves.size())
	await t.frames(2)
	t.check(menus.result_victory and menus.result_onward and game.won_onward, "winning the city leads to the hospital")
	_button(menus, Loc.t("next_stage")).pressed.emit()
	await t.frames(5)
	t.check(menus.screen == "campaign", "next mission opens the tactical route")
	_begin(menus)
	await t.frames(4)
	level = game.level
	last = Campaign.waves(3)
	t.check(level.stage == 3 and level.layout == load("res://resources/levels/hospital_layout.tres") and level.wave_set == last, "the next stage loads hospital layout and waves")
	t.check(level.geometry.find_child("HospitalMain", true, false) != null, "the hospital has its own geometry")
	t.check(level.geometry.find_child("HospitalRoof", true, false) != null and level.geometry.find_child("ClinicCanopy-1", true, false) != null, "hospital has a rooftop and detailed entrance canopy")
	for side: int in [-1, 1]:
		var wing: MeshInstance3D = level.geometry.find_child("HospitalDoorWing%d" % side, true, false)
		t.check(wing != null and (wing.mesh as BoxMesh).size.y > 15.0 and wing.position.y - (wing.mesh as BoxMesh).size.y * 0.5 > 4.0, "hospital door wing has upper floors without blocking its entrance")
	var wing_windows: MultiMeshInstance3D = level.geometry.find_child("HospitalDoorWingWindows", true, false)
	t.check(wing_windows != null and wing_windows.multimesh.instance_count == 48, "both near door wings have three floors of batched windows")
	var clinic_windows: MultiMeshInstance3D = level.geometry.find_child("ClinicFrontWindows", true, false)
	t.check(clinic_windows != null and clinic_windows.multimesh.instance_count == 24, "the side clinics have four storeys of front windows")
	_end(game, true, last.waves.size())
	await t.frames(2)
	for index: int in range(4, stages):
		t.check(menus.result_onward, "a later stage follows")
		_button(menus, Loc.t("next_stage")).pressed.emit()
		await t.frames(5)
		t.check(menus.screen == "campaign" and menus.tactical_route.selected == index, "the next checkpoint is selected on the same route")
		_begin(menus)
		await t.frames(4)
		level = game.level
		last = Campaign.waves(index)
		t.check(level.stage == index and level.wave_set == last, "next loads stage %d with its waves" % (index + 1))
		t.equal(level.director.wave_count(), 3, "stage %d runs exactly three waves" % (index + 1))
		t.equal(level.support_turrets.size(), 2 if index >= 6 else 0, "support turrets begin in the third district")
		for turret: SupportTurret in level.support_turrets:
			t.check(turret.enabled and turret.position.x * float(turret.lane_side) > 0.0, "support turret starts on its assigned side")
		if index >= 6 and index < 9:
			t.check(level.geometry.find_child("TunnelEnd", true, false) != null, "the metro stage has its own scenery")
			t.check(level.geometry.find_child("SandbagLine", true, false) != null and level.geometry.find_child("FiringPlatform", true, false) != null, "metro gunner stands behind a full sandbag line")
			t.check(level.geometry.find_child("GateLeafA", true, false) != null and level.geometry.find_child("WallPatch", true, false) != null, "metro doors coincide with the two attack targets")
			t.check(level.environment.background_mode == Environment.BG_COLOR and level.geometry.find_child("TunnelLeft", true, false) != null, "metro is enclosed with a deep dark tunnel")
			for batch_name: String in ["MetroUtilityMetal", "MetroBoothPanels", "MetroBoothGlass", "MetroEmergencyIndicators", "MetroWetFloor"]:
				var batch: MultiMeshInstance3D = level.geometry.get_node_or_null(batch_name) as MultiMeshInstance3D
				t.check(batch != null and batch.multimesh.instance_count > 0, "metro detail %s is batched" % batch_name)
				if batch != null:
					t.check(batch.find_children("*", "CollisionObject3D", true, false).is_empty(), "metro decoration does not block routes")
		if index >= 24:
			var landmark_name: String = "RefineryStorageTanks" if index < 27 else "CitadelReinforcedBastions"
			t.check(level.geometry.get_node_or_null(landmark_name) != null, "late district has dedicated geometry")
		if index >= 9:
			var landmarks: Node3D = level.geometry.get_node_or_null("DistrictLandmarks%d" % Campaign.district(index))
			t.check(landmarks != null, "stage %d has its district landmarks" % (index + 1))
			if index % 3 == 0 and landmarks != null:
				var batches: Array[Node] = landmarks.find_children("*", "MultiMeshInstance3D", true, false)
				var details: int = 0
				var clear_lanes: bool = true
				for node: Node in batches:
					var batch: MultiMeshInstance3D = node as MultiMeshInstance3D
					details += batch.multimesh.instance_count
				var district_details: DistrictLandmarks = landmarks as DistrictLandmarks
				for at: Vector3 in district_details.detail_origins:
					clear_lanes = clear_lanes and absf(at.x) > 20.0 and at.z < -90.0
				t.check(batches.size() >= 2 and batches.size() <= 3 and details >= 12 and details == district_details.detail_origins.size(), "district %d has detailed, batched architecture" % Campaign.district(index))
				t.check(clear_lanes, "district %d details stay out of combat lanes" % Campaign.district(index))
				t.check(landmarks.find_children("*", "CollisionObject3D", true, false).is_empty(), "district %d landmarks have no collision" % Campaign.district(index))
		_end(game, true, last.waves.size())
		await t.frames(2)
	t.check(menus.result_victory and not menus.result_onward and not game.won_onward, "winning the thirtieth ends the campaign")
	t.check(_has_text(menus, Loc.t("victory_title")) and _button(menus, Loc.t("next_stage")) == null, "with the victory screen, and no next stage to go to")
	t.equal(int(Profile.data.stats.stages_cleared), stages, "every stage is won")
	t.equal(int(Profile.data.stats.best_wave), Campaign.total_waves(), "and the record is the last wave of the siege")
	_button(menus, Loc.t("main_menu")).pressed.emit()
	await t.frames(5)
	t.check(_has_text(menus, Loc.t("best_run", [stages, last.waves.size()])), "and the record as the last wave of the last stage")
	_open_armory(menus)
	await t.frames(2)
	var locked: int = 0
	for index: int in stages:
		if menus.stage_choices.is_locked(index):
			locked += 1
	t.check(locked == 0 and menus.stage_choices.selected == stages - 1, "the armory shows the last stage lit")
	# A profile that loses its progress under a running game (a save wiped from outside) cannot leave a locked stage playable.
	Profile.reset()
	Profile.set_setting("language", "en")
	_begin(menus)
	await t.frames(4)
	t.check(game.stage == stages - 1 and game.level.stage == stages - 1, "all stages remain available after resetting the profile")
	game.to_menu()
	await t.frames(5)
	_open_armory(menus)
	await t.frames(2)
	t.check(menus.stage_choices.selected == stages - 1 and not menus.stage_choices.is_locked(1), "the armory keeps all stages open")
	game.queue_free()
	await t.frames(2)

	# The game opened again later: it offers the newest stage that is open.
	Profile.reset()
	Profile.data.stats.stages_cleared = 1
	game = (load("res://scenes/main.tscn") as PackedScene).instantiate()
	root.add_child(game)
	await t.frames(3)
	t.equal(game.stage, 1, "a player who has won the first stage is offered the second on opening the game")
	game.menus.show_arsenal()
	await t.frames(2)
	t.equal(game.menus.stage_choices.selected, 1, "lit in the armory")
	t.equal(game.level.stage, 1, "with the street laid for it")
	game.queue_free()
	await t.frames(2)
	Profile.reset()
	Profile.data.stats.stages_cleared = stages
	game = (load("res://scenes/main.tscn") as PackedScene).instantiate()
	root.add_child(game)
	await t.frames(3)
	t.equal(game.stage, stages - 1, "one who has won them all, the last")
	game.queue_free()
	await t.frames(2)
	root.size = old_size
	Profile.reset()
