class_name MenuWidgets
extends RefCounted
## Touch-sized controls for the settings screen and the decoration of the
## menus. They follow the layout direction of the screen they are on: in
## Persian a switch is "on" to the left and a slider fills from the right.


class Switch:
	extends Control
	## An on/off switch. The whole row it sits in may forward a tap to `flip`.
	signal toggled(pressed: bool)

	const TRACK := Vector2(88.0, 42.0)

	var pressed: bool = false
	var accent: Color = UITheme.AMBER
	## Where the knob is drawn: slides from 0 (off) to 1 (on).
	var knob: float = 0.0

	func _init(start: bool = false) -> void:
		pressed = start
		knob = 1.0 if start else 0.0
		custom_minimum_size = Vector2(TRACK.x + 8.0, 72.0)
		mouse_filter = Control.MOUSE_FILTER_STOP
		focus_mode = Control.FOCUS_NONE

	func _gui_input(event: InputEvent) -> void:
		if event is InputEventMouseButton and event.button_index == MOUSE_BUTTON_LEFT and event.pressed:
			flip()
			accept_event()

	func flip() -> void:
		set_pressed(not pressed)

	func set_pressed(value: bool) -> void:
		if pressed == value:
			return
		pressed = value
		Sound.play("ui_toggle", -9.0, 1.0 if pressed else 0.84)
		toggled.emit(pressed)
		queue_redraw()

	func _process(delta: float) -> void:
		var goal: float = 1.0 if pressed else 0.0
		if not is_equal_approx(knob, goal):
			knob = move_toward(knob, goal, delta * 9.0)
			queue_redraw()

	func _draw() -> void:
		var rtl: bool = is_layout_rtl()
		var origin := Vector2(0.0 if rtl else size.x - TRACK.x, (size.y - TRACK.y) * 0.5)
		var radius: float = TRACK.y * 0.5
		var track: Color = Color(0.065, 0.12, 0.16, 0.95).lerp(accent.darkened(0.25), knob)
		draw_circle(origin + Vector2(radius, radius), radius, track, true, -1.0, true)
		draw_circle(origin + Vector2(TRACK.x - radius, radius), radius, track, true, -1.0, true)
		draw_rect(Rect2(origin + Vector2(radius, 0.0), Vector2(TRACK.x - radius * 2.0, TRACK.y)), track)
		var travel: float = (1.0 - knob) if rtl else knob
		var middle := origin + Vector2(lerpf(radius, TRACK.x - radius, travel), radius)
		draw_circle(middle, radius - 5.0, Color(0.97, 0.95, 0.9) if pressed else Color(0.62, 0.62, 0.6), true, -1.0, true)


class SlideBar:
	extends Control
	## A slider with a grabber big enough for a thumb; the whole height of its row takes the drag.
	signal value_changed(value: float)
	signal released

	const PAD: float = 20.0

	var min_value: float = 0.0
	var max_value: float = 1.0
	var step: float = 0.05
	var value: float = 0.0
	var dragging: bool = false
	var accent: Color = UITheme.AMBER

	func _init(low: float = 0.0, high: float = 1.0, by: float = 0.05, start: float = 0.0) -> void:
		min_value = low
		max_value = high
		step = by
		value = clampf(start, low, high)
		custom_minimum_size = Vector2(300.0, 72.0)
		mouse_filter = Control.MOUSE_FILTER_STOP
		focus_mode = Control.FOCUS_NONE

	func _gui_input(event: InputEvent) -> void:
		if event is InputEventMouseButton and event.button_index == MOUSE_BUTTON_LEFT:
			dragging = event.pressed
			if event.pressed:
				set_from(event.position.x)
			else:
				released.emit()
			queue_redraw()
			accept_event()
		elif event is InputEventMouseMotion and dragging:
			set_from(event.position.x)
			accept_event()

	func fraction() -> float:
		return clampf((value - min_value) / maxf(max_value - min_value, 0.0001), 0.0, 1.0)

	## Moves the value to where `x` (in this control's coordinates) falls on the track.
	func set_from(x: float) -> void:
		var along: float = clampf((x - PAD) / maxf(size.x - PAD * 2.0, 1.0), 0.0, 1.0)
		if is_layout_rtl():
			along = 1.0 - along
		set_value(lerpf(min_value, max_value, along))

	func set_value(raw: float) -> void:
		var stepped: float = clampf(min_value + snappedf(raw - min_value, step), min_value, max_value)
		if is_equal_approx(stepped, value):
			return
		value = stepped
		value_changed.emit(value)
		queue_redraw()

	func _draw() -> void:
		var rtl: bool = is_layout_rtl()
		var y: float = size.y * 0.5
		var from: float = PAD
		var to: float = size.x - PAD
		var at: float = lerpf(to, from, fraction()) if rtl else lerpf(from, to, fraction())
		draw_line(Vector2(from, y), Vector2(to, y), Color(0.0, 0.0, 0.0, 0.7), 10.0)
		draw_circle(Vector2(from, y), 5.0, Color(0.0, 0.0, 0.0, 0.7))
		draw_circle(Vector2(to, y), 5.0, Color(0.0, 0.0, 0.0, 0.7))
		draw_line(Vector2(to if rtl else from, y), Vector2(at, y), accent, 6.0)
		draw_circle(Vector2(at, y), 22.0 if dragging else 18.0, Color(0.97, 0.95, 0.9), true, -1.0, true)
		draw_arc(Vector2(at, y), 22.0 if dragging else 18.0, 0.0, TAU, 32, accent, 3.0, true)


class Glyph:
	extends Control
	## An outline from the HUD's icon set, drawn in the middle of its box.
	var kind: String = "gun"
	var length: float = 80.0
	var ink: Color = UITheme.TEXT

	func _init(icon: String = "gun", icon_length: float = 80.0) -> void:
		kind = icon
		length = icon_length
		mouse_filter = Control.MOUSE_FILTER_IGNORE

	func set_ink(color: Color) -> void:
		if ink != color:
			ink = color
			queue_redraw()

	func _notification(what: int) -> void:
		if what == NOTIFICATION_RESIZED:
			queue_redraw()

	func _draw() -> void:
		HudWidgets.draw_icon(self, kind, size * 0.5, length, ink)


class Choices:
	extends GridContainer
	## A row (or two) of choices of which exactly one is lit. A choice may carry an outline over its
	## name, and may be locked: drawn dim under a padlock, and deaf to the thumb.
	signal chosen(index: int)

	## Height of the strip an outline is drawn in, above the name of its choice.
	const GLYPH_STRIP: float = 40.0

	var buttons: Array[Button] = []
	var glyphs: Array[Glyph] = []
	var locked: Array[int] = []
	var selected: int = -1
	var glyph_strip: float = GLYPH_STRIP
	var content_bottom: float = 4.0
	var allow_reselect: bool = false
	var accent: Color = UITheme.AMBER
	var corner_radius: int = 6

	func _init(labels: Array = [], start: int = 0, icons: Array = [], wrap_after: int = 0) -> void:
		# One row unless the caller asks to wrap (the title's five guns).
		if wrap_after > 0 and labels.size() > wrap_after:
			columns = wrap_after
		else:
			columns = maxi(labels.size(), 1)
		size_flags_horizontal = Control.SIZE_EXPAND_FILL
		add_theme_constant_override("h_separation", 6)
		add_theme_constant_override("v_separation", 6)
		for index: int in labels.size():
			var button := Button.new()
			button.text = labels[index]
			button.focus_mode = Control.FOCUS_NONE
			button.clip_text = false
			button.autowrap_mode = TextServer.AUTOWRAP_OFF
			button.custom_minimum_size = Vector2(0.0, 84.0)
			button.size_flags_horizontal = Control.SIZE_EXPAND_FILL
			button.add_theme_font_override("font", UITheme.font(true))
			var type_size: int = 24 if icons.is_empty() else (18 if labels.size() >= 5 else 21)
			button.add_theme_font_size_override("font_size", UITheme.font_size(type_size))
			button.pressed.connect(_choose.bind(index))
			add_child(button)
			buttons.append(button)
			UITheme.trim_button(button, Color(UITheme.AMBER, 0.5))
			var glyph: Glyph = null
			if index < icons.size() and String(icons[index]) != "":
				glyph = Glyph.new(String(icons[index]), 34.0 if String(icons[index]) == "grenade" else 84.0)
				glyph.set_anchors_and_offsets_preset(Control.PRESET_TOP_WIDE)
				glyph.offset_top = 4.0
				glyph.offset_bottom = GLYPH_STRIP
				button.add_child(glyph)
			glyphs.append(glyph)
		select(start)

	func select(index: int) -> void:
		selected = index
		for place: int in buttons.size():
			var button: Button = buttons[place]
			var lit: bool = place == index
			var back: Color = Color(0.31, 0.16, 0.035, 0.98) if lit else Color(0.045, 0.10, 0.14, 0.97)
			var rim: Color = accent.lightened(0.15) if lit else Color(UITheme.CYAN, 0.52)
			var ink: Color = accent.lightened(0.5) if lit else UITheme.TEXT
			if locked.has(place):
				back = Color(0.085, 0.088, 0.092, 0.8)
				rim = Color(0.34, 0.33, 0.3, 0.5)
				ink = Color(UITheme.MUTED, 0.55)
			UITheme.trim_button(button, Color(accent if lit else UITheme.CYAN, 0.9 if lit else 0.45))
			for key: String in ["normal", "hover", "pressed", "disabled"]:
				var state_back: Color = back
				var state_rim: Color = rim
				if not locked.has(place) and key == "hover":
					state_back = back.lightened(0.08)
					state_rim = accent.lightened(0.25)
				elif not locked.has(place) and key == "pressed":
					state_back = back.darkened(0.25)
					state_rim = accent
				var style: StyleBoxFlat = UITheme.button_plate(state_back, state_rim, 12, corner_radius)
				if glyphs[place] != null:
					# The name sits under its outline.
					style.content_margin_top = glyph_strip
					style.content_margin_bottom = content_bottom
				button.add_theme_stylebox_override(key, style)
			for key: String in ["font_color", "font_hover_color", "font_pressed_color", "font_focus_color", "font_disabled_color"]:
				button.add_theme_color_override(key, ink)
			if glyphs[place] != null:
				glyphs[place].set_ink(ink)

	## Closes a choice: it cannot be taken until whatever opens it has happened.
	func lock(index: int) -> void:
		if index < 0 or index >= buttons.size() or locked.has(index):
			return
		locked.append(index)
		buttons[index].disabled = true
		var padlock := Glyph.new("lock", 22.0)
		padlock.ink = Color(UITheme.MUTED, 0.8)
		padlock.set_anchors_and_offsets_preset(Control.PRESET_TOP_RIGHT)
		padlock.offset_left = -34.0
		padlock.offset_top = 6.0
		padlock.offset_right = -6.0
		padlock.offset_bottom = 34.0
		buttons[index].add_child(padlock)
		select(selected)

	func is_locked(index: int) -> bool:
		return locked.has(index)

	func _choose(index: int) -> void:
		if (index == selected and not allow_reselect) or locked.has(index):
			return
		select(index)
		Sound.play("ui_toggle", -9.0)
		chosen.emit(index)


class Row:
	extends HBoxContainer
	## One setting: its name at the reading edge, its control at the other. A tap anywhere on a switch row flips the switch.
	var toggle: Switch

	func _init() -> void:
		add_theme_constant_override("separation", 16)
		# The whole row is the target, and it is as tall as a button.
		custom_minimum_size = Vector2(0.0, UITheme.TOUCH)
		mouse_filter = Control.MOUSE_FILTER_STOP

	func _gui_input(event: InputEvent) -> void:
		if toggle != null and event is InputEventMouseButton and event.button_index == MOUSE_BUTTON_LEFT and event.pressed:
			toggle.flip()
			accept_event()


class Stripes:
	extends Control
	## The yellow-and-black warning tape of the gate, as a rule above a title.
	func _init() -> void:
		mouse_filter = Control.MOUSE_FILTER_IGNORE
		custom_minimum_size = Vector2(0.0, 12.0)
		clip_contents = true

	func _draw() -> void:
		draw_rect(Rect2(Vector2.ZERO, size), Color(0.07, 0.07, 0.07, 0.95))
		var step: float = size.y * 2.2
		var x: float = -size.y
		while x < size.x + size.y:
			draw_colored_polygon(PackedVector2Array([Vector2(x, size.y), Vector2(x + size.y, 0.0), Vector2(x + size.y + step * 0.5, 0.0),
				Vector2(x + step * 0.5, size.y)]), UITheme.AMBER.darkened(0.08))
			x += step


class Shade:
	extends Control
	## Darkens the side of the screen a menu column stands on and lets the street show on the other.
	var reach: float = 0.62

	func _init() -> void:
		mouse_filter = Control.MOUSE_FILTER_IGNORE

	func _notification(what: int) -> void:
		if what == NOTIFICATION_RESIZED or what == NOTIFICATION_LAYOUT_DIRECTION_CHANGED:
			queue_redraw()

	func _draw() -> void:
		var dark := Color(0.02, 0.022, 0.026, 0.9)
		var clear := Color(0.02, 0.022, 0.026, 0.0)
		var solid: float = size.x * reach * 0.42
		var far: float = size.x * reach
		if is_layout_rtl():
			draw_rect(Rect2(size.x - solid, 0.0, solid, size.y), dark)
			draw_polygon(PackedVector2Array([Vector2(size.x - far, 0.0), Vector2(size.x - solid, 0.0), Vector2(size.x - solid, size.y),
				Vector2(size.x - far, size.y)]), PackedColorArray([clear, dark, dark, clear]))
		else:
			draw_rect(Rect2(0.0, 0.0, solid, size.y), dark)
			draw_polygon(PackedVector2Array([Vector2(solid, 0.0), Vector2(far, 0.0), Vector2(far, size.y), Vector2(solid, size.y)]),
				PackedColorArray([dark, clear, clear, dark]))


class Rule:
	extends Control
	## A hairline between groups.
	var color: Color = UITheme.LINE

	func _init(height: float = 2.0) -> void:
		mouse_filter = Control.MOUSE_FILTER_IGNORE
		custom_minimum_size = Vector2(0.0, height)

	func _draw() -> void:
		draw_rect(Rect2(0.0, size.y * 0.5 - 0.75, size.x, 1.5), color)


class Pictogram:
	extends Control
	## One of the HUD's pictograms, for use inside a menu row.
	var kind: String = "skull"
	var color: Color = UITheme.TEXT

	func _init(icon: String = "skull", side: float = 30.0, ink: Color = UITheme.TEXT) -> void:
		kind = icon
		color = ink
		mouse_filter = Control.MOUSE_FILTER_IGNORE
		custom_minimum_size = Vector2(side, side)

	func _draw() -> void:
		HudWidgets.draw_icon(self, kind, size * 0.5, minf(size.x, size.y), color)


class TacticalRoute:
	extends Control
	## A single operations chart, with six checkpoints per row and a continuous serpentine route.
	var cleared: int = 0
	var selected: int = 0
	var completed_mask: int = 0

	func _init() -> void:
		mouse_filter = Control.MOUSE_FILTER_IGNORE

	static func point(index: int) -> Vector2:
		var row: int = index / 6
		var column: int = index % 6
		if row % 2 == 1:
			column = 5 - column
		return Vector2(0.078 + float(column) * 0.116, 0.246 + float(row) * 0.163)

	func set_progress(completed: int, chosen: int, mask: int = 0) -> void:
		cleared = clampi(completed, 0, Campaign.count())
		completed_mask = mask | ((1 << cleared) - 1)
		selected = clampi(chosen, 0, Campaign.count() - 1)
		queue_redraw()

	func _notification(what: int) -> void:
		if what == NOTIFICATION_RESIZED:
			queue_redraw()

	func _draw() -> void:
		var area := Rect2(Vector2(0.012, 0.145) * size, Vector2(0.705, 0.82) * size)
		draw_rect(area, Color(0.015, 0.045, 0.075, 0.52))
		for column: int in 15:
			var x: float = area.position.x + area.size.x * float(column) / 14.0
			draw_line(Vector2(x, area.position.y), Vector2(x, area.end.y), Color(UITheme.CYAN, 0.10), 1.0)
		for row: int in 11:
			var y: float = area.position.y + area.size.y * float(row) / 10.0
			draw_line(Vector2(area.position.x, y), Vector2(area.end.x, y), Color(UITheme.CYAN, 0.10), 1.0)
		draw_rect(area, Color(UITheme.CYAN, 0.55), false, 2.0)
		for index: int in range(1, Campaign.count()):
			var start: Vector2 = point(index - 1) * size
			var finish: Vector2 = point(index) * size
			var secured: bool = (completed_mask & (1 << index)) != 0 and (completed_mask & (1 << (index - 1))) != 0
			var color: Color = UITheme.GREEN if secured else (UITheme.AMBER if index == cleared else Color(UITheme.CYAN, 0.62))
			draw_line(start, finish, Color(0.01, 0.02, 0.02, 0.92), 9.0, true)
			draw_line(start, finish, Color(color, 0.17), 8.0, true)
			if secured:
				draw_line(start, finish, color, 4.0, true)
			else:
				draw_dashed_line(start, finish, color, 3.0, 9.0)
			var mid := start.lerp(finish, 0.5)
			var direction := start.direction_to(finish)
			var side := direction.orthogonal() * 6
			draw_colored_polygon(PackedVector2Array([mid + direction * 8, mid - direction * 5 + side, mid - direction * 5 - side]), color)
		var focus := point(selected) * size
		var extent := Vector2(0.039, 0.055) * size + Vector2(4, 4)
		draw_rect(Rect2(focus - extent, extent * 2), UITheme.TEXT, false, 2.0)
		var objective: Vector2 = point(mini(cleared, Campaign.count() - 1)) * size
		draw_arc(objective, 47.0, 0.0, TAU, 48, UITheme.AMBER, 2.0, true)


class WeaponReadout:
	extends HBoxContainer
	## A compact live comparison strip below the weapon photograph.
	var values: Array[Label] = []
	var bars: Array[ProgressBar] = []

	func _init() -> void:
		add_theme_constant_override("separation", 9)
		mouse_filter = Control.MOUSE_FILTER_IGNORE
		for key: String in ["spec_damage", "spec_rate", "spec_capacity", "spec_reload"]:
			var card := PanelContainer.new()
			card.size_flags_horizontal = Control.SIZE_EXPAND_FILL
			card.mouse_filter = Control.MOUSE_FILTER_IGNORE
			card.add_theme_stylebox_override("panel", UITheme.box(UITheme.PANEL, UITheme.LINE, 4, 1, 8))
			add_child(card)
			var column := VBoxContainer.new()
			column.add_theme_constant_override("separation", 2)
			card.add_child(column)
			var caption: Label = UITheme.label(Loc.t(key), 15, UITheme.MUTED, true)
			caption.horizontal_alignment = HORIZONTAL_ALIGNMENT_CENTER
			caption.clip_text = true
			column.add_child(caption)
			var value: Label = UITheme.label("—", 23, UITheme.CYAN, true)
			value.horizontal_alignment = HORIZONTAL_ALIGNMENT_CENTER
			column.add_child(value)
			values.append(value)
			var bar := ProgressBar.new()
			bar.custom_minimum_size = Vector2(0, 6)
			bar.max_value = 1.0
			bar.show_percentage = false
			bar.mouse_filter = Control.MOUSE_FILTER_IGNORE
			bar.add_theme_stylebox_override("background", UITheme.box(UITheme.INK, UITheme.LINE, 2, 0, 0))
			bar.add_theme_stylebox_override("fill", UITheme.box(UITheme.CYAN, UITheme.CYAN, 2, 0, 0))
			column.add_child(bar)
			bars.append(bar)

	func set_weapon(data: WeaponData, level: int) -> void:
		var damage: float = data.damage * (1.0 + 0.12 * level)
		var rate: float = 1.0 / maxf(data.fire_interval, 0.001)
		var capacity: float = float(data.magazine_size)
		var reload: float = data.reload_time
		values[0].text = Loc.number(roundi(damage))
		values[1].text = Loc.number("%.1f" % rate) + "/s"
		values[2].text = Loc.number(data.magazine_size)
		values[3].text = Loc.number("%.1f" % reload) + "s"
		bars[0].value = clampf(damage / 120.0, 0.0, 1.0)
		bars[1].value = clampf(rate / 35.0, 0.0, 1.0)
		bars[2].value = clampf(capacity / 600.0, 0.0, 1.0)
		bars[3].value = clampf(1.0 - reload / 8.0, 0.0, 1.0)
