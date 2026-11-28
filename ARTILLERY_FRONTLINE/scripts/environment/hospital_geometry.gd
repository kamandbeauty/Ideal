extends Node3D
## A self-contained hospital district. Repeated windows share a MultiMesh;
## only the ground and permanent barriers need collision. Gate and patch
## projectile plates are owned by CityLevel and disappear on breach.

var materials: Dictionary = {}


func _ready() -> void:
	_setup_materials()
	_build_hospital()
	_build_shared_defenses()


func _setup_materials() -> void:
	materials["concrete"] = _material(Color(0.52, 0.53, 0.50))
	materials["wall"] = _material(Color(0.68, 0.69, 0.64))
	materials["hospital_tile"] = _material(Color(0.83, 0.84, 0.81))
	materials["hospital_tile"].roughness = 0.76
	materials["trim"] = _material(Color(0.29, 0.34, 0.34))
	materials["glass"] = _material(Color(0.09, 0.16, 0.18), 0.35)
	materials["road"] = _material(Color(0.20, 0.22, 0.22))
	materials["red"] = _material(Color(0.58, 0.045, 0.035))
	materials["white"] = _material(Color(0.78, 0.79, 0.74))
	materials["yellow"] = _material(Color(0.82, 0.63, 0.24))
	materials["rubber"] = _material(Color(0.055, 0.055, 0.055))
	_textured("road", "asphalt", Vector3(35, 35, 1))
	_textured("concrete", "concrete", Vector3(4, 3, 1))
	_textured("wall", "hospital_facade_detail", Vector3(4, 2, 1))
	_textured("hospital_tile", "hospital_ceramic_facade", Vector3(4, 2, 1))
	_textured("trim", "metal", Vector3(4, 2, 1))


func _build_hospital() -> void:
	_box("HospitalGround", Vector3(0, -0.25, -77), Vector3(150, 0.5, 190), "road", true)
	# The gun is on the roof of the near hospital, not on a wall looking at it.
	# The roof ends just forward of the mount; it does not cover the firing lanes.
	_box("HospitalMain", Vector3(0, 1.9, 5), Vector3(31, 3.8, 16), "hospital_tile", true)
	_box("HospitalRoof", Vector3(0, 3.95, 5), Vector3(32, 0.1, 16), "concrete")
	_box("HospitalRoofEdge", Vector3(0, 4.08, -2.95), Vector3(30, 0.16, 0.35), "trim")
	_hospital_upper_wings()
	# A ruined city block on the far side of the road frames the approach.
	_box("CityBlockWest", Vector3(-25, 12, -150), Vector3(26, 24, 14), "wall", true)
	_box("CityBlockEast", Vector3(25, 12, -150), Vector3(26, 24, 14), "concrete", true)
	_windows()
	for side: int in [-1, 1]:
		var cx: float = side * 25.0
		_box("CityCornice%d" % side, Vector3(cx, 24.1, -150), Vector3(27, 0.5, 15), "trim")
		for floor_index: int in 4:
			_box("CitySill%d_%d" % [side, floor_index], Vector3(cx, 3.0 + floor_index * 5.2, -142.8), Vector3(25, 0.28, 0.25), "trim")
		for col: int in 3:
			_box("CityColumn%d_%d" % [side, col], Vector3(cx - 9 + col * 9, 12, -142.82), Vector3(0.35, 23, 0.25), "concrete")
	# Two damaged wings frame the forecourt without blocking the avenue.
	_box("WestClinic", Vector3(-39, 11, -95), Vector3(14, 22, 38), "hospital_tile", true)
	_box("EastClinic", Vector3(39, 11, -95), Vector3(14, 22, 38), "hospital_tile", true)
	_box("WestClinicStripe", Vector3(-31.9, 7, -95), Vector3(0.2, 1.2, 36), "red")
	_box("EastClinicStripe", Vector3(31.9, 7, -95), Vector3(0.2, 1.2, 36), "red")
	_clinic_windows()
	for side: int in [-1, 1]:
		_box("ClinicRoof%d" % side, Vector3(side * 39, 22.2, -95), Vector3(15, 0.6, 39), "trim")
		_box("ClinicSign%d" % side, Vector3(side * 39, 20.5, -75.8), Vector3(5.4, 1.4, 0.2), "white")
		_box("ClinicCrossV%d" % side, Vector3(side * 39, 20.5, -75.65), Vector3(0.45, 1.1, 0.12), "red")
		_box("ClinicCrossH%d" % side, Vector3(side * 39, 20.5, -75.60), Vector3(1.2, 0.4, 0.12), "red")
	# A weathered entrance canopy, pillars, signage and medical clutter along
	# the shoulders: all decoration stays out of zombie navigation lanes.
	for side: int in [-1, 1]:
		var cx: float = side * 39.0
		_box("ClinicCanopy%d" % side, Vector3(cx, 4.1, -74.0), Vector3(13.5, 0.45, 4), "trim")
		for shift: float in [-5.0, 5.0]:
			_box("CanopySupport%d_%s" % [side, shift], Vector3(cx + shift, 2, -72.5), Vector3(0.3, 4, 0.3), "trim")
		_box("ClinicDoors%d" % side, Vector3(cx, 1.8, -75.75), Vector3(4.2, 3.6, 0.15), "glass")
		_box("ClinicDoorDivider%d" % side, Vector3(cx, 1.8, -75.62), Vector3(0.15, 3.6, 0.15), "trim")
		_box("ClinicStep%d" % side, Vector3(cx, 0.12, -73.5), Vector3(9, 0.24, 3), "concrete")
		_box("MedicalCart%d" % side, Vector3(side * 25.5, 0.85, -87), Vector3(2.4, 1.5, 1.5), "trim")
		_box("MedicalCartTop%d" % side, Vector3(side * 25.5, 1.65, -87), Vector3(2.5, 0.1, 1.6), "white")
		_box("ClinicBarrier%d" % side, Vector3(side * 28.5, 0.7, -62), Vector3(3.5, 1.4, 0.4), "concrete")
		for lamp_index: int in 3:
			var lamp_z: float = -58.0 - lamp_index * 17.0
			_box("LampPost%d_%d" % [side, lamp_index], Vector3(side * 29, 3.7, lamp_z), Vector3(0.22, 7.4, 0.22), "trim")
			_box("LampHead%d_%d" % [side, lamp_index], Vector3(side * 28.2, 7.5, lamp_z), Vector3(1.8, 0.2, 0.55), "white")
	# Two ambulances frame the battlefield, away from the walkable center lanes.
	_ambulance(Vector3(-22.0, 0, -70), "WestAmbulance")
	_ambulance(Vector3(22.0, 0, -70), "EastAmbulance")
	for index: int in 8:
		_box("RoadMark%d" % index, Vector3(0, 0.02, -58.0 - index * 9.0), Vector3(0.25, 0.04, 4.2), "yellow")
	for index: int in 4:
		var x: float = -14.0 + index * 9.0
		_box("QuarantineBlock%d" % index, Vector3(x, 0.5, -49), Vector3(2.5, 1.0, 0.5), "concrete")
		_box("QuarantineWarning%d" % index, Vector3(x, 0.7, -48.7), Vector3(2.2, 0.28, 0.1), "yellow")
	# Small wreckage around the shoulders, not across the firing lanes.
	for side: int in [-1, 1]:
		for index: int in 4:
			_box("Debris%d_%d" % [side, index], Vector3(side * (24.0 + index * 1.4), 0.3, -50 - index * 8), Vector3(2.2, 0.6, 1.4), "concrete")


## Upper storeys start above the existing doors. Their collision does not
## intersect ground-level routes or the separate destructible door plates.
func _hospital_upper_wings() -> void:
	var windows: Array[Transform3D] = []
	for side: int in [-1, 1]:
		var x: float = -17.9 if side < 0 else 17.75
		var inner: float = -16.69 if side < 0 else 16.54
		_box("HospitalDoorWing%d" % side, Vector3(x, 13.0, -24), Vector3(2.2, 16.4, 48), "hospital_tile", true)
		_box("HospitalDoorWingRoof%d" % side, Vector3(x, 21.3, -24), Vector3(2.8, 0.4, 48), "trim")
		for floor_index: int in 3:
			var y: float = 7.1 + floor_index * 4.8
			_box("DoorWingSill%d_%d" % [side, floor_index], Vector3(inner, y - 1.6, -24), Vector3(0.25, 0.3, 47), "trim")
			for col: int in 8:
				windows.append(Transform3D(Basis.IDENTITY, Vector3(inner, y, -43.5 + col * 5.6)))
	_batch_windows("HospitalDoorWingWindows", Vector3(0.14, 2.5, 3.0), windows)


## Both distant clinics have four visible floors. Their repeated windows are
## batched rather than requiring one draw call per pane on a phone.
func _clinic_windows() -> void:
	var inner: Array[Transform3D] = []
	var fronts: Array[Transform3D] = []
	for side: int in [-1, 1]:
		for floor_index: int in 4:
			var y: float = 5.7 + floor_index * 4.2
			for col: int in 5:
				inner.append(Transform3D(Basis.IDENTITY, Vector3(side * 31.85, y, -110 + col * 6)))
			for col: int in 3:
				fronts.append(Transform3D(Basis.IDENTITY, Vector3(side * 39 + (col - 1) * 3.7, y, -75.9)))
	_batch_windows("ClinicSideWindows", Vector3(0.2, 2.4, 2.7), inner)
	_batch_windows("ClinicFrontWindows", Vector3(2.4, 2.3, 0.18), fronts)


func _batch_windows(batch_name: String, dimensions: Vector3, positions: Array[Transform3D]) -> void:
	var window_mesh := BoxMesh.new()
	window_mesh.size = dimensions
	window_mesh.material = materials["glass"]
	var batch := MultiMesh.new()
	batch.transform_format = MultiMesh.TRANSFORM_3D
	batch.mesh = window_mesh
	batch.instance_count = positions.size()
	for index: int in positions.size():
		batch.set_instance_transform(index, positions[index])
	var instance := MultiMeshInstance3D.new()
	instance.name = batch_name
	instance.multimesh = batch
	add_child(instance)
	# An inset trim batch gives the existing panes a narrow architectural frame.
	# This is decoration only, with no new collision or gameplay geometry.
	var frame_mesh := BoxMesh.new()
	if dimensions.x < dimensions.z:
		frame_mesh.size = Vector3(dimensions.x * 0.65, dimensions.y + 0.20, dimensions.z + 0.20)
	else:
		frame_mesh.size = Vector3(dimensions.x + 0.20, dimensions.y + 0.20, dimensions.z * 0.65)
	frame_mesh.material = materials["trim"]
	var frames := MultiMesh.new()
	frames.transform_format = MultiMesh.TRANSFORM_3D
	frames.mesh = frame_mesh
	frames.instance_count = positions.size()
	for i: int in positions.size():
		frames.set_instance_transform(i, positions[i])
	var frame_instance := MultiMeshInstance3D.new()
	frame_instance.name = batch_name + "Frames"
	frame_instance.multimesh = frames
	frame_instance.cast_shadow = GeometryInstance3D.SHADOW_CASTING_SETTING_OFF
	add_child(frame_instance)


func _build_shared_defenses() -> void:
	# Defenses line the sides of the court with actual openings at gate and patch.
	_wall_segment("WestWallFar", -16.8, -39.0, 18.0)
	_wall_segment("WestWallNear", -16.8, -12.0, 22.0)
	_wall_segment("EastWallFar", 16.65, -35.25, 25.5)
	_wall_segment("EastWallNear", 16.65, -7.0, 17.0)
	# The two attack targets are hospital doors in the near wings. CityLevel
	# owns their collision plates, so a breach still removes the matching plate.
	_box("WallPatch", Vector3(-16.8, 1.9, -26.5), Vector3(0.6, 3.8, 7), "glass")
	_box("GateLeafA", Vector3(16.65, 2.1, -20.75), Vector3(0.4, 4.2, 3.5), "glass")
	_box("GateLeafB", Vector3(16.65, 2.1, -17.25), Vector3(0.4, 4.2, 3.5), "glass")
	for side: int in [-1, 1]:
		var x: float = side * 16.65
		var z: float = -26.5 if side < 0 else -19.0
		_box("DoorHeader%d" % side, Vector3(x, 4.5, z), Vector3(0.8, 0.6, 8), "white")
		_box("DoorCrossV%d" % side, Vector3(x - side * 0.45, 4.5, z), Vector3(0.1, 0.46, 0.2), "red")
		_box("DoorCrossH%d" % side, Vector3(x - side * 0.46, 4.5, z), Vector3(0.1, 0.18, 0.7), "red")
		for offset: float in [-3.7, 3.7]:
			_box("DoorFrame%d_%s" % [side, offset], Vector3(x, 2.0, z + offset), Vector3(0.8, 4.0, 0.35), "trim")

func _textured(key: String, texture_name: String, scale: Vector3) -> void:
	var material: StandardMaterial3D = materials[key]
	material.albedo_texture = load("res://assets/textures/world/" + texture_name + ".jpg")
	material.uv1_scale = scale
	material.texture_filter = BaseMaterial3D.TEXTURE_FILTER_LINEAR_WITH_MIPMAPS


func _material(color: Color, metallic: float = 0.0) -> StandardMaterial3D:
	var material := StandardMaterial3D.new()
	material.albedo_color = color
	material.roughness = 0.88
	material.metallic = metallic
	return material


func _box(part_name: String, at: Vector3, dimensions: Vector3, material_key: String, collidable: bool = false) -> MeshInstance3D:
	var part := MeshInstance3D.new()
	part.name = part_name
	var mesh := BoxMesh.new()
	mesh.size = dimensions
	part.mesh = mesh
	part.material_override = materials[material_key]
	part.position = at
	add_child(part)
	if collidable:
		var body := StaticBody3D.new()
		body.collision_layer = Layers.WORLD
		body.collision_mask = 0
		var shape := CollisionShape3D.new()
		var box := BoxShape3D.new()
		box.size = dimensions
		shape.shape = box
		body.add_child(shape)
		part.add_child(body)
	return part


func _wall_segment(part_name: String, x: float, z: float, length: float) -> void:
	_box(part_name, Vector3(x, 2.3, z), Vector3(0.65, 4.6, length), "concrete", true)
	_box(part_name + "Stripe", Vector3(x - signf(x) * 0.38, 3.2, z), Vector3(0.10, 0.35, length - 0.1), "red")


func _windows() -> void:
	var windows := MultiMeshInstance3D.new()
	windows.name = "HospitalWindows"
	var mesh := BoxMesh.new()
	mesh.size = Vector3(3.3, 2.4, 0.18)
	var multi := MultiMesh.new()
	multi.transform_format = MultiMesh.TRANSFORM_3D
	multi.mesh = mesh
	multi.instance_count = 48
	for side_index: int in 2:
		var center: float = -25.0 if side_index == 0 else 25.0
		for floor_index: int in 4:
			for col: int in 6:
				var x: float = center - 10.0 + col * 4.0
				var index: int = side_index * 24 + floor_index * 6 + col
				multi.set_instance_transform(index, Transform3D(Basis.IDENTITY, Vector3(x, 4.6 + floor_index * 5.2, -142.84)))
	windows.multimesh = multi
	windows.material_override = materials["glass"]
	add_child(windows)


func _ambulance(at: Vector3, prefix: String) -> void:
	_box(prefix + "Body", at + Vector3(0, 1.6, 0), Vector3(4.1, 2.5, 7.0), "white")
	_box(prefix + "Cab", at + Vector3(0, 2.35, 2.1), Vector3(3.8, 1.25, 2.4), "glass")
	_box(prefix + "Stripe", at + Vector3(0, 1.65, 0), Vector3(4.18, 0.46, 6.85), "red")
	_box(prefix + "Light", at + Vector3(0, 3.05, 1.8), Vector3(1.2, 0.2, 0.35), "red")
	for side: int in [-1, 1]:
		for front: int in [-1, 1]:
			_box(prefix + "Wheel%d%d" % [side, front], at + Vector3(side * 2.1, 0.65, front * 2.25), Vector3(0.5, 1.25, 1.25), "rubber")
		_box(prefix + "CrossV%d" % side, at + Vector3(side * 2.13, 2.35, -1.4), Vector3(0.08, 0.9, 0.3), "red")
		_box(prefix + "CrossH%d" % side, at + Vector3(side * 2.14, 2.35, -1.4), Vector3(0.08, 0.3, 0.9), "red")
