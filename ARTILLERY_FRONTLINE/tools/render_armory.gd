extends SceneTree
## Offline armory art baker. Runs with the real renderer, never in the APK.
## Each transparent portrait is framed from the same scene/model as combat.
const IDS: Array[String] = ["twin_hmg", "rotary_gun", "dual_mauler", "bushmaster", "gilded_minigun", "rpg_launcher", "heavy_rpg", "frag_grenade", "blast_grenade"]
const RESOLUTION := Vector2i(960, 540)
var output: String = ""


func _initialize() -> void:
	_run.call_deferred()


func _run() -> void:
	for arg: String in OS.get_cmdline_user_args():
		if arg.begins_with("--out="):
			output = arg.trim_prefix("--out=")
	if output.is_empty() or DisplayServer.get_name() == "headless":
		push_error("A rendered display and --out=DIR are required")
		quit(1)
		return
	if DirAccess.make_dir_recursive_absolute(output) != OK and not DirAccess.dir_exists_absolute(output):
		quit(1)
		return
	var profile: Node = root.get_node("Profile")
	profile.set("persist", false)
	profile.call("reset")
	for id: String in IDS:
		if not await _render(id, profile):
			push_error("Armory render failed: " + id)
			quit(1)
			return
	print("Rendered all nine armory portraits and thumbnails")
	quit(0)


func _render(id: String, profile: Node) -> bool:
	var viewport := SubViewport.new()
	viewport.size = RESOLUTION
	viewport.transparent_bg = true
	viewport.own_world_3d = true
	viewport.render_target_update_mode = SubViewport.UPDATE_ALWAYS
	root.add_child(viewport)
	var scene := Node3D.new()
	viewport.add_child(scene)
	var world := WorldEnvironment.new()
	var environment := Environment.new()
	environment.background_mode = Environment.BG_COLOR
	environment.background_color = Color(0, 0, 0, 0)
	environment.ambient_light_source = Environment.AMBIENT_SOURCE_COLOR
	environment.ambient_light_color = Color(0.65, 0.76, 0.87)
	environment.ambient_light_energy = 0.75
	world.environment = environment
	scene.add_child(world)
	var model: Node3D
	if id.ends_with("grenade"):
		var packed: PackedScene = load("res://assets/models/weapons/frag_grenade.glb")
		model = packed.instantiate() as Node3D
		if id == "blast_grenade":
			model.scale = Vector3(1.2, 1.35, 1.2)
		scene.add_child(model)
	else:
		var family: String = "rpg_launcher" if id == "heavy_rpg" else id
		var packed: PackedScene = load("res://scenes/weapons/%s.tscn" % family)
		model = packed.instantiate() as Node3D
		if id == "heavy_rpg":
			model.set("data", profile.call("launcher_data", id))
		scene.add_child(model)
		model.call("select", 0.0, true)
	model.process_mode = Node.PROCESS_MODE_DISABLED
	# Combat materials and scene-authored kit remain intact; no generic substitute.
	await process_frame
	var bounds := AABB()
	var have_bounds: bool = false
	for node: Node in model.find_children("*", "MeshInstance3D", true, false):
		var mesh: MeshInstance3D = node as MeshInstance3D
		if mesh.mesh == null or not mesh.is_visible_in_tree():
			continue
		var box: AABB = mesh.global_transform * mesh.get_aabb()
		if box.size.length_squared() <= 0.000001:
			continue
		bounds = bounds.merge(box) if have_bounds else box
		have_bounds = true
	if not have_bounds:
		viewport.queue_free()
		return false
	var center: Vector3 = bounds.get_center()
	var direction := Vector3(1.0, 0.44, -0.85).normalized()
	var camera := Camera3D.new()
	camera.projection = Camera3D.PROJECTION_ORTHOGONAL
	camera.keep_aspect = Camera3D.KEEP_HEIGHT
	scene.add_child(camera)
	var distance: float = maxf(2.0, bounds.size.length() * 3.0)
	camera.position = center + direction * distance
	camera.look_at(center, Vector3.UP)
	var right: Vector3 = camera.global_basis.x
	var up: Vector3 = camera.global_basis.y
	var min_x: float = INF
	var max_x: float = -INF
	var min_y: float = INF
	var max_y: float = -INF
	for i: int in 8:
		var point := bounds.position + Vector3(bounds.size.x if i & 1 else 0.0, bounds.size.y if i & 2 else 0.0, bounds.size.z if i & 4 else 0.0)
		var relative: Vector3 = point - center
		min_x = minf(min_x, relative.dot(right))
		max_x = maxf(max_x, relative.dot(right))
		min_y = minf(min_y, relative.dot(up))
		max_y = maxf(max_y, relative.dot(up))
	var aspect: float = float(RESOLUTION.x) / float(RESOLUTION.y)
	camera.size = maxf(max_y - min_y, (max_x - min_x) / aspect) * 1.18
	camera.near = 0.01
	camera.far = distance * 4.0
	camera.current = true
	_light(scene, Vector3(1.0, 0.8, -0.7), Color(0.79, 0.93, 1.0), 1.9)
	_light(scene, Vector3(-1.0, 0.55, 0.8), Color(0.18, 0.76, 1.0), 1.5)
	_light(scene, Vector3(0.2, 0.9, 1.0), Color(1.0, 0.59, 0.24), 1.35)
	for frame: int in 4:
		await process_frame
		await RenderingServer.frame_post_draw
	var image: Image = viewport.get_texture().get_image()
	viewport.render_target_update_mode = SubViewport.UPDATE_DISABLED
	var ok: bool = false
	if image != null and not image.is_empty():
		var used: Rect2i = image.get_used_rect()
		if used.size.x > 40 and used.size.y > 40 and image.get_pixel(0, 0).a < 0.15:
			ok = image.save_png(output.path_join("stand_%s_cutout.png" % id)) == OK
			# Fit the visible silhouette to the card without stretching it.
			var region := used.grow(6).intersection(Rect2i(Vector2i.ZERO, image.get_size()))
			var thumb := image.get_region(region)
			var ratio := minf(320.0 / thumb.get_width(), 180.0 / thumb.get_height())
			thumb.resize(roundi(thumb.get_width() * ratio), roundi(thumb.get_height() * ratio), Image.INTERPOLATE_LANCZOS)
			ok = ok and thumb.save_png(output.path_join("%s.png" % id)) == OK
	viewport.queue_free()
	await process_frame
	return ok


func _light(scene: Node3D, at: Vector3, color: Color, energy: float) -> void:
	var light := DirectionalLight3D.new()
	light.light_color = color
	light.light_energy = energy
	light.shadow_enabled = false
	scene.add_child(light)
	light.position = at
	light.look_at(Vector3.ZERO, Vector3.UP)
