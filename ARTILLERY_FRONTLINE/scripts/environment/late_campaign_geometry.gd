extends "res://scripts/environment/stadium_geometry.gd"
## Dedicated late-campaign layouts; repeated decorative geometry is batched.
## The city route and defense contract stays intact. No scenery blocks the lanes.
@export var citadel: bool = false


func _ready() -> void:
	_setup_materials()
	(materials["road"] as StandardMaterial3D).albedo_color = Color(0.42, 0.44, 0.45) if citadel else Color(0.55, 0.48, 0.38)
	(materials["concrete"] as StandardMaterial3D).albedo_color = Color(0.40, 0.44, 0.46) if citadel else Color(0.53, 0.49, 0.42)
	(materials["trim"] as StandardMaterial3D).albedo_color = Color(0.21, 0.29, 0.31)
	materials["late_steel"] = _material(Color(0.24, 0.31, 0.35), 0.42)
	materials["late_rust"] = _material(Color(0.52, 0.24, 0.10), 0.18)
	materials["late_mark"] = _material(Color(0.84, 0.61, 0.18))
	materials["late_dark"] = _material(Color(0.08, 0.10, 0.11))
	var lamp := _material(Color(0.9, 0.42, 0.12))
	lamp.emission_enabled = true
	lamp.emission = Color(1.0, 0.28, 0.08)
	lamp.emission_energy_multiplier = 0.9
	materials["late_lamp"] = lamp
	_box("LateCampaignGround", Vector3(0, -0.25, -77), Vector3(150, 0.5, 190), "road", true)
	_box("LateCampaignPlatform", Vector3(0, 1.9, 5), Vector3(31, 3.8, 16), "concrete", true)
	_box("LateCampaignPlatformTop", Vector3(0, 3.95, 5), Vector3(32, 0.1, 16), "concrete")
	_defenses()
	if citadel:
		_fortress()
	else:
		_refinery()


func _refinery() -> void:
	var tanks: Array[Transform3D] = []
	var collars: Array[Transform3D] = []
	var steel: Array[Transform3D] = []
	var rust: Array[Transform3D] = []
	var marks: Array[Transform3D] = []
	var lamps: Array[Transform3D] = []
	for side: int in [-1, 1]:
		for i: int in 3:
			var x: float = float(side) * (37.0 + float(i % 2) * 11.0)
			var z: float = -65.0 - float(i) * 23.0
			_detail(tanks, Vector3(x, 6.5, z), Vector3(13.0, 13.0, 13.0))
			_detail(collars, Vector3(x, 12.9, z), Vector3(13.5, 0.5, 13.5))
			_detail(collars, Vector3(x, 2.0, z), Vector3(13.4, 0.5, 13.4))
			_detail(steel, Vector3(x - float(side) * 6.0, 7.0, z), Vector3(0.5, 14.0, 0.5))
			_detail(rust, Vector3(x, 14.0, z), Vector3(3.0, 2.4, 3.0))
		for z: float in [-120.0, -100.0, -80.0]:
			_detail(steel, Vector3(side * 28, 10.0, z), Vector3(0.7, 20.0, 0.7))
			_detail(lamps, Vector3(side * 28, 16.0, z + 0.5), Vector3(0.6, 0.8, 0.4))
		_detail(steel, Vector3(side * 28, 20.0, -100), Vector3(0.8, 0.8, 42))
		for i: int in 10:
			_detail(marks, Vector3(side * 12.5, 0.016, -48.0 - i * 7.0), Vector3(0.3, 0.025, 3.2))
	_detail(rust, Vector3(0, 18.5, -127), Vector3(66.0, 1.1, 1.1))
	_detail(steel, Vector3(0, 20.4, -127), Vector3(66.0, 0.7, 0.7))
	var tank_mesh := CylinderMesh.new()
	tank_mesh.top_radius = 0.5
	tank_mesh.bottom_radius = 0.5
	tank_mesh.height = 1.0
	tank_mesh.radial_segments = 24
	tank_mesh.rings = 1
	_batch("RefineryStorageTanks", tanks, tank_mesh, materials["late_steel"])
	var band_mesh := CylinderMesh.new()
	band_mesh.top_radius = 0.5
	band_mesh.bottom_radius = 0.5
	band_mesh.height = 1.0
	band_mesh.radial_segments = 24
	_batch("RefineryTankBands", collars, band_mesh, materials["late_rust"])
	_batch("RefineryPipeSupports", steel, BoxMesh.new(), materials["late_steel"])
	_batch("RefineryTransferPipes", rust, BoxMesh.new(), materials["late_rust"])
	_batch("RefineryWarningPaint", marks, BoxMesh.new(), materials["late_mark"])
	_batch("RefineryWarningLights", lamps, BoxMesh.new(), materials["late_lamp"])


func _fortress() -> void:
	var blocks: Array[Transform3D] = []
	var steel: Array[Transform3D] = []
	var lights: Array[Transform3D] = []
	var openings: Array[Transform3D] = []
	var marks: Array[Transform3D] = []
	for side: int in [-1, 1]:
		for row: int in 3:
			var z: float = -75.0 - row * 22.0
			_detail(blocks, Vector3(side * 42.0, 11.0, z), Vector3(15, 22, 16))
			_detail(steel, Vector3(side * 42.0, 22.0, z), Vector3(17, 1.0, 18))
			for slot: int in 4:
				_detail(blocks, Vector3(side * 42.0 + (slot - 1.5) * 4.0, 24.0, z + 8.0), Vector3(2.5, 4.0, 2.0))
				_detail(openings, Vector3(side * 42.0 + (slot - 1.5) * 3.0, 14.0, z + 8.1), Vector3(0.8, 4.0, 0.3))
		for i: int in 5:
			_detail(steel, Vector3(side * 28.0, 8.0, -66.0 - i * 13.0), Vector3(0.55, 16.0, 0.55))
			_detail(lights, Vector3(side * 28.0, 15.0, -65.6 - i * 13.0), Vector3(0.8, 0.5, 0.6))
		for i: int in 9:
			_detail(marks, Vector3(side * 10.0, 0.017, -45.0 - i * 9.0), Vector3(0.22, 0.025, 4.0))
		_detail(blocks, Vector3(side * 25.0, 15.0, -153), Vector3(29, 30, 5))
	_detail(steel, Vector3(0, 31.0, -153), Vector3(80, 2.5, 5))
	_detail(openings, Vector3(0, 11, -153), Vector3(21, 22, 3.8))
	for i: int in 11:
		_detail(blocks, Vector3(-38.0 + i * 7.6, 34.0, -153), Vector3(4.0, 4.5, 5.2))
	_batch("CitadelReinforcedBastions", blocks, BoxMesh.new(), materials["concrete"])
	_batch("CitadelSteelParapets", steel, BoxMesh.new(), materials["late_steel"])
	_batch("CitadelRedBeacons", lights, BoxMesh.new(), materials["late_lamp"])
	_batch("CitadelObservationSlits", openings, BoxMesh.new(), materials["late_dark"])
	_batch("CitadelApproachMarkings", marks, BoxMesh.new(), materials["late_mark"])
