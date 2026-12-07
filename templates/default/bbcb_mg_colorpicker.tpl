<!-- INCLUDE simple_header.tpl -->

<style type="text/css">
#cp_box { max-width: 440px; margin: 10px auto; padding: 12px; border: 1px solid #888; border-radius: 6px; background: #f4f4f4; color: #222; font-family: sans-serif; font-size: 13px; }
#cp_main { display: flex; gap: 12px; align-items: flex-start; }
#cp_sv_wrap { position: relative; width: 200px; height: 200px; flex: none; }
#cp_sv { display: block; width: 200px; height: 200px; border: 1px solid #666; cursor: crosshair; touch-action: none; }
#cp_sv_cursor { position: absolute; width: 12px; height: 12px; margin: -6px 0 0 -6px; border: 2px solid #fff; border-radius: 50%; box-shadow: 0 0 0 1px #000; pointer-events: none; }
#cp_hue { width: 200px; margin: 8px 0 0 0; padding: 0; height: 14px; -webkit-appearance: none; appearance: none; border: 1px solid #666; border-radius: 3px; background: linear-gradient(to right, #f00 0%, #ff0 17%, #0f0 33%, #0ff 50%, #00f 67%, #f0f 83%, #f00 100%); }
#cp_hue::-webkit-slider-thumb { -webkit-appearance: none; width: 8px; height: 20px; background: #fff; border: 1px solid #000; border-radius: 2px; cursor: pointer; }
#cp_hue::-moz-range-thumb { width: 8px; height: 20px; background: #fff; border: 1px solid #000; border-radius: 2px; cursor: pointer; }
#cp_values { flex: 1; min-width: 0; }
#cp_preview { height: 40px; border: 1px solid #666; border-radius: 4px; margin-bottom: 8px; cursor: pointer; }
#cp_values label { display: inline-block; width: 18px; font-family: monospace; }
#cp_values .cp_line { display: flex; align-items: center; gap: 3px; margin-bottom: 4px; }
#cp_values input[type=text], #cp_values input[type=number] { width: 52px; padding: 2px 3px; font-family: monospace; font-size: 12px; box-sizing: border-box; }
#cp_values input#cp_hex { width: 84px; }
#cp_palette { display: grid; grid-template-columns: repeat(12, 1fr); gap: 3px; margin-top: 12px; }
#cp_palette span { display: block; aspect-ratio: 1 / 1; border: 1px solid rgba(0, 0, 0, 0.35); border-radius: 3px; cursor: pointer; }
#cp_palette span:hover { outline: 2px solid #000; }
#cp_actions { display: flex; justify-content: space-between; align-items: center; margin-top: 12px; }
</style>

<div id="cp_box">
	<div id="cp_main">
		<div>
			<div id="cp_sv_wrap"><canvas id="cp_sv" width="200" height="200"></canvas><div id="cp_sv_cursor"></div></div>
			<input type="range" id="cp_hue" min="0" max="360" step="1" value="0" />
		</div>
		<div id="cp_values">
			<div id="cp_preview"></div>
			<div class="cp_line"><label for="cp_hex">#</label><input type="text" id="cp_hex" maxlength="7" autocomplete="off" spellcheck="false" /></div>
			<div class="cp_line"><label for="cp_r">R</label><input type="number" id="cp_r" min="0" max="255" /></div>
			<div class="cp_line"><label for="cp_g">G</label><input type="number" id="cp_g" min="0" max="255" /></div>
			<div class="cp_line"><label for="cp_b">B</label><input type="number" id="cp_b" min="0" max="255" /></div>
			<div class="cp_line"><label for="cp_h">H</label><input type="number" id="cp_h" min="0" max="360" />&deg;</div>
			<div class="cp_line"><label for="cp_s">S</label><input type="number" id="cp_s" min="0" max="100" />%</div>
			<div class="cp_line"><label for="cp_l">L</label><input type="number" id="cp_l" min="0" max="100" />%</div>
		</div>
	</div>
	<div id="cp_palette"></div>
	<div id="cp_actions">
		<button type="button" id="cp_apply" class="btn btn-primary btn-sm mainoption">{L_SUBMIT}</button>
		<a href="#" id="cp_close" class="genmed">{L_CLOSE_WINDOW}</a>
	</div>
</div>

<script type="text/javascript">
// <![CDATA[
// Note: the template engine strips braces holding only digits or words (regex quantifiers like {6}): do not use them in this inline script.
(function () {
	var cp_form = '{BBCB_MG_CP_FORM}';
	var cp_object = '{BBCB_MG_CP_OBJECT}';
	var cp_tag = '{BBCB_MG_CP_TAG}';
	var cp_is_ext = {BBCB_MG_CP_IS_EXT};
	var cp_is_plain = {BBCB_MG_CP_IS_PLAIN};

	var canvas = document.getElementById('cp_sv');
	var ctx = canvas.getContext('2d');
	var cursor = document.getElementById('cp_sv_cursor');
	var hue_input = document.getElementById('cp_hue');
	var preview = document.getElementById('cp_preview');
	var palette = document.getElementById('cp_palette');
	var fields = {
		hex: document.getElementById('cp_hex'),
		r: document.getElementById('cp_r'),
		g: document.getElementById('cp_g'),
		b: document.getElementById('cp_b'),
		h: document.getElementById('cp_h'),
		s: document.getElementById('cp_s'),
		l: document.getElementById('cp_l')
	};

	// State: hue 0-360, saturation and value 0-1 (HSV)
	var state = { h: 0, s: 1, v: 1 };

	function clamp(n, min, max)
	{
		n = parseFloat(n);
		if (isNaN(n))
		{
			return min;
		}
		return Math.max(min, Math.min(max, n));
	}

	function hsv_to_rgb(h, s, v)
	{
		var c = v * s;
		var hp = (h % 360) / 60;
		var x = c * (1 - Math.abs((hp % 2) - 1));
		var r = 0;
		var g = 0;
		var b = 0;
		if (hp < 1) { r = c; g = x; }
		else if (hp < 2) { r = x; g = c; }
		else if (hp < 3) { g = c; b = x; }
		else if (hp < 4) { g = x; b = c; }
		else if (hp < 5) { r = x; b = c; }
		else { r = c; b = x; }
		var m = v - c;
		return [Math.round((r + m) * 255), Math.round((g + m) * 255), Math.round((b + m) * 255)];
	}

	function rgb_to_hsv(r, g, b)
	{
		r = r / 255;
		g = g / 255;
		b = b / 255;
		var max = Math.max(r, g, b);
		var min = Math.min(r, g, b);
		var d = max - min;
		var h = 0;
		if (d !== 0)
		{
			if (max === r) { h = 60 * (((g - b) / d) % 6); }
			else if (max === g) { h = 60 * (((b - r) / d) + 2); }
			else { h = 60 * (((r - g) / d) + 4); }
		}
		if (h < 0) { h += 360; }
		return { h: h, s: (max === 0) ? 0 : (d / max), v: max };
	}

	function hsv_to_hsl(h, s, v)
	{
		var l = v * (1 - (s / 2));
		var sl = ((l === 0) || (l === 1)) ? 0 : ((v - l) / Math.min(l, 1 - l));
		return [h, sl, l];
	}

	function hsl_to_hsv(h, s, l)
	{
		var v = l + (s * Math.min(l, 1 - l));
		var sv = (v === 0) ? 0 : (2 * (1 - (l / v)));
		return { h: h, s: sv, v: v };
	}

	function to_hex(rgb)
	{
		var out = '#';
		var i;
		for (i = 0; i < 3; i++)
		{
			out += ('0' + rgb[i].toString(16)).slice(-2);
		}
		return out;
	}

	function parse_hex(value)
	{
		value = String(value).replace(/^\s+|\s+$/g, '').toLowerCase();
		if (value.charAt(0) === '#')
		{
			value = value.substring(1);
		}
		if (!/^[0-9a-f]+$/.test(value))
		{
			return null;
		}
		if (value.length === 3)
		{
			value = value.charAt(0) + value.charAt(0) + value.charAt(1) + value.charAt(1) + value.charAt(2) + value.charAt(2);
		}
		if (value.length !== 6)
		{
			return null;
		}
		return [parseInt(value.substring(0, 2), 16), parseInt(value.substring(2, 4), 16), parseInt(value.substring(4, 6), 16)];
	}

	function draw_sv()
	{
		var w = canvas.width;
		var h = canvas.height;
		ctx.fillStyle = to_hex(hsv_to_rgb(state.h, 1, 1));
		ctx.fillRect(0, 0, w, h);
		var white = ctx.createLinearGradient(0, 0, w, 0);
		white.addColorStop(0, 'rgba(255,255,255,1)');
		white.addColorStop(1, 'rgba(255,255,255,0)');
		ctx.fillStyle = white;
		ctx.fillRect(0, 0, w, h);
		var black = ctx.createLinearGradient(0, 0, 0, h);
		black.addColorStop(0, 'rgba(0,0,0,0)');
		black.addColorStop(1, 'rgba(0,0,0,1)');
		ctx.fillStyle = black;
		ctx.fillRect(0, 0, w, h);
	}

	// Refresh every control from the state, except the field being typed in
	function render(skip)
	{
		var rgb = hsv_to_rgb(state.h, state.s, state.v);
		var hsl = hsv_to_hsl(state.h, state.s, state.v);
		var hex = to_hex(rgb);
		draw_sv();
		cursor.style.left = (state.s * canvas.width) + 'px';
		cursor.style.top = ((1 - state.v) * canvas.height) + 'px';
		preview.style.backgroundColor = hex;
		hue_input.value = Math.round(state.h);
		var values = {
			hex: hex,
			r: rgb[0],
			g: rgb[1],
			b: rgb[2],
			h: Math.round(hsl[0]),
			s: Math.round(hsl[1] * 100),
			l: Math.round(hsl[2] * 100)
		};
		var key;
		for (key in values)
		{
			if (key !== skip)
			{
				fields[key].value = values[key];
			}
		}
	}

	function set_from_rgb(rgb, skip)
	{
		var hsv = rgb_to_hsv(rgb[0], rgb[1], rgb[2]);
		// Keep the current hue when the color is a gray (hue is undefined there)
		state = { h: (hsv.s === 0) ? state.h : hsv.h, s: hsv.s, v: hsv.v };
		render(skip);
	}

	function get_target()
	{
		var doc = cp_is_ext ? ((window.opener && !window.opener.closed) ? window.opener.document : null) : document;
		if (!doc)
		{
			return null;
		}
		if (doc.forms[cp_form] && doc.forms[cp_form].elements[cp_object])
		{
			return doc.forms[cp_form].elements[cp_object];
		}
		return doc.getElementById(cp_object);
	}

	function apply_color()
	{
		var hex = to_hex(hsv_to_rgb(state.h, state.s, state.v));
		var target = get_target();
		if (!target)
		{
			return;
		}

		if (cp_is_plain)
		{
			target.value = hex;
		}
		else
		{
			var open_tag = '[' + cp_tag + '=' + hex + ']';
			var close_tag = '[/' + cp_tag + ']';
			var start = (typeof target.selectionStart === 'number') ? target.selectionStart : target.value.length;
			var end = (typeof target.selectionEnd === 'number') ? target.selectionEnd : start;
			var selected = target.value.substring(start, end);
			target.value = target.value.substring(0, start) + open_tag + selected + close_tag + target.value.substring(end);
			// With a selection keep it inside the tags, otherwise put the caret between them
			var caret_start = start + open_tag.length;
			var caret_end = caret_start + selected.length;
			if (target.setSelectionRange)
			{
				target.setSelectionRange(caret_start, caret_end);
			}
		}

		target.dispatchEvent(new Event('change', { bubbles: true }));
		target.focus();
		if (window.opener && cp_is_ext)
		{
			window.opener.focus();
		}
	}

	// Saturation / value area
	function pick_sv(e)
	{
		var rect = canvas.getBoundingClientRect();
		state.s = clamp((e.clientX - rect.left) / rect.width, 0, 1);
		state.v = 1 - clamp((e.clientY - rect.top) / rect.height, 0, 1);
		render('');
	}
	var dragging = false;
	canvas.addEventListener('pointerdown', function (e) {
		dragging = true;
		canvas.setPointerCapture(e.pointerId);
		pick_sv(e);
	});
	canvas.addEventListener('pointermove', function (e) {
		if (dragging)
		{
			pick_sv(e);
		}
	});
	canvas.addEventListener('pointerup', function () { dragging = false; });
	canvas.addEventListener('pointercancel', function () { dragging = false; });

	hue_input.addEventListener('input', function () {
		state.h = clamp(hue_input.value, 0, 360);
		render('');
	});

	// Numeric / hex fields
	fields.hex.addEventListener('input', function () {
		var rgb = parse_hex(fields.hex.value);
		if (rgb)
		{
			set_from_rgb(rgb, 'hex');
		}
	});
	fields.hex.addEventListener('keydown', function (e) {
		if (e.key === 'Enter')
		{
			e.preventDefault();
			apply_color();
		}
	});
	function rgb_field_changed(name)
	{
		var rgb = [clamp(fields.r.value, 0, 255), clamp(fields.g.value, 0, 255), clamp(fields.b.value, 0, 255)];
		rgb = [Math.round(rgb[0]), Math.round(rgb[1]), Math.round(rgb[2])];
		set_from_rgb(rgb, name);
	}
	function hsl_field_changed(name)
	{
		var hsv = hsl_to_hsv(clamp(fields.h.value, 0, 360), clamp(fields.s.value, 0, 100) / 100, clamp(fields.l.value, 0, 100) / 100);
		state = hsv;
		render(name);
	}
	fields.r.addEventListener('input', function () { rgb_field_changed('r'); });
	fields.g.addEventListener('input', function () { rgb_field_changed('g'); });
	fields.b.addEventListener('input', function () { rgb_field_changed('b'); });
	fields.h.addEventListener('input', function () { hsl_field_changed('h'); });
	fields.s.addEventListener('input', function () { hsl_field_changed('s'); });
	fields.l.addEventListener('input', function () { hsl_field_changed('l'); });

	// Palette: grays and darks, then 11 hues + 1 gray in 4 lightness steps
	function hsl_to_hex(h, s, l)
	{
		var hsv = hsl_to_hsv(h, s / 100, l / 100);
		return to_hex(hsv_to_rgb(hsv.h, hsv.s, hsv.v));
	}
	var palette_colors = ['#000000', '#222222', '#444444', '#666666', '#888888', '#aaaaaa', '#cccccc', '#eeeeee', '#ffffff', '#800000', '#808000', '#008080'];
	var hues = [0, 30, 55, 90, 140, 175, 200, 225, 260, 290, 325];
	var lights = [30, 45, 60, 75];
	var i;
	var j;
	for (j = 0; j < lights.length; j++)
	{
		for (i = 0; i < 12; i++)
		{
			palette_colors.push((i < hues.length) ? hsl_to_hex(hues[i], 85, lights[j]) : hsl_to_hex(0, 0, lights[j] + 5));
		}
	}
	for (i = 0; i < palette_colors.length; i++)
	{
		var swatch = document.createElement('span');
		swatch.style.backgroundColor = palette_colors[i];
		swatch.setAttribute('data-color', palette_colors[i]);
		swatch.title = palette_colors[i];
		palette.appendChild(swatch);
	}
	palette.addEventListener('click', function (e) {
		var rgb = parse_hex(e.target.getAttribute('data-color') || '');
		if (rgb)
		{
			set_from_rgb(rgb, '');
		}
	});
	palette.addEventListener('dblclick', function (e) {
		if (e.target.getAttribute('data-color'))
		{
			apply_color();
		}
	});

	preview.addEventListener('click', apply_color);
	document.getElementById('cp_apply').addEventListener('click', apply_color);
	document.getElementById('cp_close').addEventListener('click', function (e) {
		e.preventDefault();
		window.close();
	});

	set_from_rgb([255, 0, 0], '');
})();
// ]]>
</script>

<!-- INCLUDE simple_footer.tpl -->
