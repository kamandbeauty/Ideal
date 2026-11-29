class_name AutoTurret
extends Node3D
## Purchased flank emplacement. This is a decorative, non-combat installation;
## each owned side reinforces the bunker through CityLevel's arcade defense stats.

var status_light: OmniLight3D


func _ready() -> void:
	_build_model()


func _process(_delta: float) -> void:
	if status_light != null:
		status_light.light_energy = 0.65 + 0.15 * sin(float(Time.get_ticks_msec()) * 0.0018)


func _build_model() -> void:
	var steel := StandardMaterial3D.new()
	steel.albedo_color = Color(0.13, 0.17, 0.18)
	steel.metallic = 0.82
	steel.roughness = 0.34
	var trim := StandardMaterial3D.new()
	trim.albedo_color = Color(0.68, 0.46, 0.19)
	trim.metallic = 0.75
	trim.roughness = 0.3
	_mesh(CylinderMesh.new(), Vector3(0.0, 0.12, 0.0), Vector3(0.78, 0.24, 0.78), steel)
	var body := BoxMesh.new()
	body.size = Vector3(0.78, 0.42, 0.82)
	_mesh(body, Vector3(0.0, 0.74, 0.0), Vector3.ONE, steel)
	# A fixed, non-rotating decorative barrel keeps the flank emplacement legible.
	var barrel := CylinderMesh.new()
	barrel.top_radius = 0.12
	barrel.bottom_radius = 0.16
	barrel.height = 1.35
	barrel.radial_segments = 10
	var barrel_mesh := MeshInstance3D.new()
	barrel_mesh.mesh = barrel
	barrel_mesh.material_override = trim
	barrel_mesh.rotation.x = PI / 2.0
	barrel_mesh.position = Vector3(0.0, 0.92, -0.64)
	add_child(barrel_mesh)
	var receiver := BoxMesh.new()
	receiver.size = Vector3(0.48, 0.28, 0.62)
	var receiver_mesh := MeshInstance3D.new()
	receiver_mesh.mesh = receiver
	receiver_mesh.material_override = steel
	receiver_mesh.position = Vector3(0.0, 0.92, -0.12)
	add_child(receiver_mesh)
	var lens := SphereMesh.new()
	lens.radius = 0.09
	lens.height = 0.18
	var lens_material := StandardMaterial3D.new()
	lens_material.albedo_color = Color(0.94, 0.54, 0.17)
	lens_material.emission_enabled = true
	lens_material.emission = Color(0.94, 0.28, 0.06)
	lens_material.emission_energy_multiplier = 1.2
	var lens_mesh := MeshInstance3D.new()
	lens_mesh.mesh = lens
	lens_mesh.material_override = lens_material
	lens_mesh.position = Vector3(0.0, 1.03, 0.35)
	add_child(lens_mesh)
	status_light = OmniLight3D.new()
	status_light.light_color = Color(1.0, 0.36, 0.08)
	status_light.omni_range = 2.4
	status_light.light_energy = 0.65
	status_light.shadow_enabled = false
	status_light.position = lens_mesh.position
	add_child(status_light)


func _mesh(mesh: Mesh, at: Vector3, size: Vector3, material: Material) -> void:
	if mesh is BoxMesh:
		(mesh as BoxMesh).size = size
	elif mesh is CylinderMesh:
		var cylinder: CylinderMesh = mesh as CylinderMesh
		cylinder.top_radius = size.x * 0.5
		cylinder.bottom_radius = size.z * 0.5
		cylinder.height = size.y
	var instance := MeshInstance3D.new()
	instance.mesh = mesh
	instance.material_override = material
	instance.position = at
	instance.cast_shadow = GeometryInstance3D.SHADOW_CASTING_SETTING_OFF
	add_child(instance)
