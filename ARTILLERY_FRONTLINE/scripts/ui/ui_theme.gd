class_name UITheme
extends RefCounted
## Look of the interface: scorched steel plates, amber for the player's own
## systems, red for anything that is going wrong.
##
## Sizes are in canvas units. The canvas is 810 units high on 16:9 and wider
## screens (a narrower one, such as a 4:3 tablet, keeps the 1440 width and
## grows taller). On a 6.5-inch 20:9 phone one unit is about 0.084 mm: an
## 88-unit control is 7.4 mm, just under Android's 48 dp (7.6 mm), and 26-unit
## text is 2.2 mm, about 14 sp.

const INK := Color(0.035, 0.04, 0.045, 0.95)
const PANEL := Color(0.055, 0.06, 0.065, 0.92)
const PLATE := Color(0.13, 0.135, 0.14, 0.95)
## Backing of HUD read-outs: dark enough to carry text over a sunlit wall, thin enough to see through.
const HUD_PLATE := Color(0.025, 0.03, 0.035, 0.6)
const LINE := Color(0.62, 0.58, 0.49, 0.55)
const TEXT := Color(0.96, 0.94, 0.88)
const MUTED := Color(0.76, 0.74, 0.68)
const AMBER := Color(0.98, 0.7, 0.2)
const RED := Color(0.94, 0.25, 0.18)
const GREEN := Color(0.56, 0.82, 0.46)
const FONT_DIR: String = "res://assets/fonts/"
## Smallest side of anything meant to be touched in a menu.
const TOUCH: float = 88.0
const BODY: int = 26
const SMALL: int = 22
## Rajdhani is drawn small on its body; this brings Latin text up to the weight of the Persian beside it.
const LATIN_SCALE: float = 1.12

static var fonts: Dictionary = {}
static var shared: Theme


## Rajdhani carries Latin text, Vazirmatn carries Persian; each falls back to the other.
static func font(heavy: bool = false) -> Font:
	var key: String = Loc.language + ("_heavy" if heavy else "_regular")
	if fonts.has(key):
		return fonts[key]
	var latin: Font = load(FONT_DIR + ("Rajdhani-SemiBold.ttf" if heavy else "Rajdhani-Medium.ttf"))
	var persian: Font = load(FONT_DIR + ("Vazirmatn-Bold.ttf" if heavy else "Vazirmatn-Medium.ttf"))
	var variation := FontVariation.new()
	if Loc.language == "fa":
		variation.base_font = persian
		variation.fallbacks = [latin]
	else:
		variation.base_font = latin
		variation.fallbacks = [persian]
	fonts[key] = variation
	return variation


## Font size for text designed at `size` units, in the language now shown.
static func font_size(size: int) -> int:
	return int(round(float(size) * (1.0 if Loc.language == "fa" else LATIN_SCALE)))


static func box(background: Color, border: Color = LINE, radius: int = 8, width: int = 1, padding: int = 16) -> StyleBoxFlat:
	var style := StyleBoxFlat.new()
	style.bg_color = background
	style.border_color = border
	style.set_border_width_all(width)
	style.set_corner_radius_all(radius)
	style.content_margin_left = padding
	style.content_margin_right = padding
	style.content_margin_top = padding * 0.6
	style.content_margin_bottom = padding * 0.6
	style.anti_aliasing = true
	return style


## One restrained, layered metal plate shared by every menu button and card.
## Borders, margins and shadows never change the size of the touch target.
static func button_plate(background: Color, border: Color, padding: int = 24, radius: int = 4) -> StyleBoxFlat:
	var style: StyleBoxFlat = box(background, border, radius, 1, padding)
	style.border_width_bottom = 5
	style.border_width_top = 2
	style.shadow_color = Color(0.0, 0.0, 0.0, 0.68)
	style.shadow_size = 7
	style.shadow_offset = Vector2(0, 5)
	return style


## Fine highlights and rivets sit inside the plate, outside its text and icon area.
## The overlay never receives input; the original Button remains the touch target.
class ButtonTrim:
	extends Control

	func _init() -> void:
		mouse_filter = Control.MOUSE_FILTER_IGNORE
		set_anchors_and_offsets_preset(Control.PRESET_FULL_RECT)

	func _notification(what: int) -> void:
		if what == NOTIFICATION_RESIZED:
			queue_redraw()

	func _draw() -> void:
		var button := get_parent() as Button
		if button == null or size.x < 60.0 or size.y < 32.0:
			return
		var color: Color = button.get_meta("trim_color", UITheme.AMBER)
		if button.disabled:
			color = Color(0.48, 0.46, 0.42, 0.32)
		var w: float = size.x
		var h: float = size.y
		var edge := Color(color.r, color.g, color.b, color.a * 0.72)
		var glint := Color(1.0, 0.91, 0.76, 0.17)
		# Layered steel bevel and restrained rust wear; keep the text center clear.
		draw_line(Vector2(18, 5), Vector2(w - 18, 5), glint, 1.4, true)
		draw_line(Vector2(18, h - 5), Vector2(w - 18, h - 5), Color(0.025, 0.022, 0.019, 0.72), 2.0, true)
		for i: int in range(16):
			var px: float = 12.0 + fmod(float(i * 47 + int(w)), maxf(1.0, w - 24.0))
			var py: float = 7.0 if i % 2 == 0 else h - 8.0
			draw_line(Vector2(px, py), Vector2(px + 3.0 + float(i % 4), py + (1.0 if i % 3 == 0 else 0.0)), Color(0.58, 0.25, 0.10, 0.46), 1.6, true)
		for i: int in range(6):
			var rx: float = 10.0 if i % 2 == 0 else w - 10.0
			var ry: float = 10.0 + float(i / 2) * maxf(10.0, (h - 20.0) / 2.0)
			draw_circle(Vector2(rx, ry), 3.5, Color(0.035, 0.033, 0.03, 0.96))
			draw_arc(Vector2(rx, ry), 2.5, PI, TAU, 8, Color(0.72, 0.59, 0.43, 0.78), 1.1, true)
		for side: float in [1.0, -1.0]:
			var x: float = 7.0 if side > 0.0 else w - 7.0
			draw_line(Vector2(x, 9), Vector2(x + side * 12.0, 9), edge, 2.0)
			draw_line(Vector2(x, 9), Vector2(x, 20), edge, 2.0)
			draw_line(Vector2(x, h - 9), Vector2(x + side * 12.0, h - 9), edge, 1.0)
			draw_circle(Vector2(x + side * 3.0, h - 13), 1.5, edge)


static func trim_button(node: Button, color: Color = AMBER) -> void:
	node.set_meta("trim_color", color)
	var trim := node.get_node_or_null("ButtonTrim") as ButtonTrim
	if trim == null:
		trim = ButtonTrim.new()
		trim.name = "ButtonTrim"
		node.add_child(trim)
	trim.queue_redraw()


static func theme() -> Theme:
	if shared != null:
		return shared
	shared = Theme.new()
	refresh_fonts()
	shared.set_color("font_color", "Label", TEXT)
	shared.set_color("font_shadow_color", "Label", Color(0, 0, 0, 0.75))
	shared.set_constant("shadow_offset_x", "Label", 1)
	shared.set_constant("shadow_offset_y", "Label", 2)
	shared.set_stylebox("normal", "Button", button_plate(Color(0.14, 0.105, 0.078, 0.98), Color(0.60, 0.39, 0.22, 0.92)))
	shared.set_stylebox("hover", "Button", button_plate(Color(0.24, 0.16, 0.095, 0.99), Color(1.0, 0.67, 0.25)))
	shared.set_stylebox("pressed", "Button", button_plate(Color(0.075, 0.055, 0.042, 0.99), Color(0.83, 0.48, 0.19)))
	shared.set_stylebox("disabled", "Button", button_plate(Color(0.055, 0.055, 0.055, 0.85), Color(0.3, 0.29, 0.26, 0.5)))
	shared.set_color("font_disabled_color", "Button", Color(0.64, 0.62, 0.57, 0.7))
	shared.set_stylebox("focus", "Button", StyleBoxEmpty.new())
	for key: String in ["font_color", "font_hover_color", "font_pressed_color", "font_focus_color"]:
		shared.set_color(key, "Button", TEXT)
	shared.set_stylebox("panel", "PanelContainer", box(PANEL, LINE, 10, 1, 28))
	shared.set_stylebox("panel", "Panel", box(PANEL, LINE, 10, 1, 28))
	return shared


## Call after the language changes: the shared theme keeps the right script first.
static func refresh_fonts() -> void:
	if shared == null:
		return
	shared.default_font = font(false)
	shared.default_font_size = font_size(BODY)
	shared.set_font("font", "Button", font(true))
	shared.set_font_size("font_size", "Button", font_size(30))


## A label that remembers how it was meant to look, so `restyle` can redo it in another language.
static func label(text: String, size: int = BODY, color: Color = TEXT, heavy: bool = false) -> Label:
	var node := Label.new()
	node.text = text
	node.set_meta("heavy", heavy)
	node.set_meta("base_size", size)
	node.add_theme_color_override("font_color", color)
	node.add_theme_color_override("font_shadow_color", Color(0, 0, 0, 0.8))
	node.add_theme_constant_override("shadow_offset_x", 1)
	node.add_theme_constant_override("shadow_offset_y", 2)
	node.mouse_filter = Control.MOUSE_FILTER_IGNORE
	restyle(node)
	return node


static func restyle(node: Label) -> void:
	node.add_theme_font_override("font", font(node.get_meta("heavy", false)))
	node.add_theme_font_size_override("font_size", font_size(int(node.get_meta("base_size", BODY))))


## Dark rim around the glyphs, for text that sits straight on the picture with no plate behind it.
static func outline(node: Label, width: int = 6) -> Label:
	node.add_theme_constant_override("outline_size", width)
	node.add_theme_color_override("font_outline_color", Color(0.0, 0.0, 0.0, 0.6))
	return node


## `style`: "plain", "accent" (the one thing this screen is for) or "danger" (asks to be confirmed).
static func button(text: String, action: Callable, style: Variant = "plain", sound: String = "click") -> Button:
	var node := Button.new()
	node.text = text
	node.custom_minimum_size = Vector2(0, TOUCH)
	node.focus_mode = Control.FOCUS_NONE
	node.add_theme_font_override("font", font(true))
	node.add_theme_font_size_override("font_size", font_size(30))
	# Older callers passed `true` for the accent look.
	var look: String = ("accent" if style else "plain") if style is bool else String(style)
	paint_button(node, look)
	node.pressed.connect(func() -> void:
		Sound.play(sound, -8.0)
		action.call())
	return node


static func paint_button(node: Button, look: String) -> void:
	for key: String in ["normal", "hover", "pressed"]:
		node.remove_theme_stylebox_override(key)
	for key: String in ["font_color", "font_hover_color", "font_pressed_color", "font_focus_color"]:
		node.remove_theme_color_override(key)
	var tone: Color = RED if look == "danger" else AMBER
	trim_button(node, Color(tone, 0.90 if look != "plain" else 0.52))
	if look == "accent" or look == "danger":
		var base := Color(0.33, 0.205, 0.105, 0.99) if look == "accent" else Color(0.27, 0.065, 0.045, 0.99)
		node.add_theme_stylebox_override("normal", button_plate(base, tone.lightened(0.18)))
		node.add_theme_stylebox_override("hover", button_plate(base.lightened(0.13), tone.lightened(0.35)))
		node.add_theme_stylebox_override("pressed", button_plate(base.darkened(0.25), tone))
		for key: String in ["font_color", "font_hover_color", "font_pressed_color", "font_focus_color"]:
			node.add_theme_color_override(key, TEXT)
