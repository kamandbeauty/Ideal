class_name SupportTurret
extends Node3D
## Fictional AI fire support, installed on the platform from district three.
## Uses the existing zombie damage model; never emits player shot/hit events.
signal scored

const RANGE: float = 65.0
const INTERVAL: float = 1.15
const DAMAGE: float = 16.0
var horde: Horde
var lane_side: int = 1
var enabled: bool = false
var cooldown: float = 0.0
var pivot: Node3D
var muzzle: MeshInstance3D
var flash_left: float = 0.0


func _ready() -> void:
	var steel := StandardMaterial3D.new()
	steel.albedo_color = Color(0.13, 0.18, 0.22)
	steel.metallic = 0.55
	steel.roughness = 0.52
	var dark := StandardMaterial3D.new()
	dark.albedo_color = Color(0.055, 0.065, 0.075)
	dark.metallic = 0.5
	var yellow := StandardMaterial3D.new()
	yellow.albedo_color = Color(0.88, 0.52, 0.10)
	_part(self, "Base", Vector3(0, 0.12, 0), Vector3(1.05, 0.24, 1.05), steel)
	_part(self, "Pedestal", Vector3(0, 0.54, 0), Vector3(0.38, 0.82, 0.38), dark)
	pivot = Node3D.new()
	pivot.position = Vector3(0, 1.05, 0)
	add_child(pivot)
	_part(pivot, "Receiver", Vector3(0, 0, -0.1), Vector3(0.46, 0.36, 0.64), steel)
	_part(pivot, "Barrel", Vector3(0, 0.01, -0.75), Vector3(0.12, 0.12, 0.95), dark)
	_part(pivot, "SideBox", Vector3(float(lane_side) * 0.31, -0.06, 0), Vector3(0.22, 0.35, 0.42), yellow)
	var hot := StandardMaterial3D.new()
	hot.shading_mode = BaseMaterial3D.SHADING_MODE_UNSHADED
	hot.albedo_color = Color(1.0, 0.58, 0.13)
	muzzle = _part(pivot, "Flash", Vector3(0, 0.01, -1.32), Vector3(0.18, 0.18, 0.25), hot)
	muzzle.visible = false
	cooldown = 0.45 if lane_side < 0 else 0.85


func _part(parent: Node3D, part_name: String, at: Vector3, dimensions: Vector3, material: Material) -> MeshInstance3D:
	var mesh := BoxMesh.new()
	mesh.size = dimensions
	mesh.material = material
	var node := MeshInstance3D.new()
	node.name = part_name
	node.mesh = mesh
	node.position = at
	node.cast_shadow = GeometryInstance3D.SHADOW_CASTING_SETTING_OFF
	parent.add_child(node)
	return node


func _physics_process(delta: float) -> void:
	flash_left = maxf(0.0, flash_left - delta)
	muzzle.visible = flash_left > 0.0
	if not enabled or horde == null:
		return
	cooldown -= delta
	if cooldown > 0.0:
		return
	cooldown = INTERVAL
	var target: Zombie = _choose_target()
	if target == null:
		cooldown = 0.25
		return
	var point: Vector3 = _target_point(target)
	pivot.look_at(point, Vector3.UP)
	flash_left = 0.075
	muzzle.visible = true
	var direction: Vector3 = (point - pivot.global_position).normalized()
	if target.take_hit(DAMAGE, false, point, direction):
		scored.emit()


func _target_point(zombie: Zombie) -> Vector3:
	return zombie.global_position + Vector3.UP * zombie.data.height() * 0.55 * zombie.scale.y


func _choose_target() -> Zombie:
	var best: Zombie = null
	var best_score: float = INF
	var origin: Vector3 = pivot.global_position
	for zombie: Zombie in horde.active:
		if not is_instance_valid(zombie) or not zombie.alive:
			continue
		var point: Vector3 = _target_point(zombie)
		var distance: float = origin.distance_to(point)
		if distance > RANGE or distance < 1.0:
			continue
		var score: float = distance + (0.0 if zombie.side == ("left" if lane_side < 0 else "right") else 18.0)
		if zombie.state == Zombie.State.ATTACK or zombie.state == Zombie.State.BREACH:
			score -= 10.0
		if score >= best_score:
			continue
		var query := PhysicsRayQueryParameters3D.create(origin, point, Layers.WORLD | Layers.DEFENSES)
		if not get_world_3d().direct_space_state.intersect_ray(query).is_empty():
			continue
		best_score = score
		best = zombie
	return best
