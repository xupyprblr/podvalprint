/**
 * Конструктор своего дизайна — page-constructor.php, inc/constructor.php.
 *
 * Макет: design/screens/Constructor.html и ConstructorStates.html.
 * Холст — DOM поверх мокапа футболки; координаты объектов хранятся в
 * сантиметрах от левого верхнего угла зоны печати, поэтому формат (A6–A3)
 * и разрешение считаются по реальному размеру на изделии.
 *
 * Состояние живёт в localStorage (макет сохраняется сам), есть отмена.
 * В корзину уходят: исходные файлы, раскладка по зонам и PNG-превью зон.
 */
(function () {
	'use strict';

	var C = window.PodvalCtor;
	var root = document.getElementById('ctor');
	if (!C || !root) return;

	/* wp_localize_script отдаёт числа верхнего уровня строками. */
	['productId', 'sleeveExtra', 'dpiGood', 'dpiMin', 'maxMb', 'serverMax', 'uploadsDays', 'bulkFrom'].forEach(function (k) { C[k] = +C[k] || 0; });

	/* ═══════════ helpers ═══════════ */

	function $(id) { return document.getElementById(id); }
	function ic(name) { return (C.icons && C.icons[name]) || ''; }
	function get(path) {
		return path.split('.').reduce(function (o, k) { return o && o[k] !== undefined ? o[k] : undefined; }, C.copy || {});
	}
	function fmt(s, args) {
		var i = 0;
		return String(s).replace(/%(?:(\d+)\$)?([sd])/g, function (m, n, type) {
			var a = n ? args[n - 1] : args[i++];
			return type === 'd' ? String(Math.round(+a || 0)) : (a == null ? '' : String(a));
		});
	}
	function t(path) {
		var v = get(path);
		return typeof v === 'string' ? fmt(v, [].slice.call(arguments, 1)) : '';
	}
	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }
	function r1(v) { return Math.round(v * 10) / 10; }
	function num(v) { return String(r1(v)).replace('.', ','); }
	function lower(s) { return String(s || '').toLowerCase(); }

	/* Цена: BYN в разметке, рубли дорисует currency.js. */
	function money(byn) {
		var s = Math.abs(byn - Math.round(byn)) < 0.001 ? String(Math.round(byn)) : byn.toFixed(2).replace(/0$/, '');
		s = s.replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
		return '<span data-price-byn="' + byn + '" data-price-short>' + s + ' Br</span>';
	}
	function currencyRefresh() {
		var cur = window.PodvalCurrency;
		if (cur && cur.refresh && cur.getCurrency && cur.getCurrency() === 'RUB') cur.refresh();
	}

	var ZONES = C.zones || [];
	var ZMAP = {};
	ZONES.forEach(function (z) { ZMAP[z.key] = z; });
	var FONTS = C.fonts || [];
	var FMAP = {};
	FONTS.forEach(function (f) { FMAP[f.family] = f; });
	var SIZES = (C.printSizes || []).slice().sort(function (a, b) { return a.w * a.h - b.w * b.h; });
	var STORE = 'podval_ctor_' + C.productId;
	var LIMIT_MB = Math.min(C.maxMb || 25, C.serverMax ? C.serverMax / 1048576 : 999);

	/* ═══════════ состояние ═══════════ */

	var S = {
		model: (C.models[0] || {}).value || '',
		color: (C.colors[0] || {}).value || '',
		qty: {},
		zone: 'front',
		objs: { front: [], back: [], left: [], right: [] },
		uploads: [],
		sel: null,
		panel: 'upload',
		zoom: 1,
		zt: {},
		frame: true,
		style: { font: (FONTS[0] || {}).family || 'Onest', color: '#ffffff', stroke: false, sc: '', ls: 0, align: 'center' },
		error: null
	};
	var seq = 1;
	function uid(p) { return p + Date.now().toString(36) + (seq++); }

	/* ═══════════ сохранение и отмена ═══════════ */

	var hist = { undo: [], redo: [], cur: '' };
	var saveTimer = null;

	function snap() { return JSON.stringify({ o: S.objs, z: S.zt }); }
	function commit() {
		var now = snap();
		if (now === hist.cur) { save(); return; }
		hist.undo.push(hist.cur);
		if (hist.undo.length > 60) hist.undo.shift();
		hist.redo = [];
		hist.cur = now;
		syncHistory();
		save();
	}
	function restore(json) {
		var d = JSON.parse(json);
		S.objs = d.o;
		S.zt = d.z || {};
		hist.cur = json;
		if (S.sel && !findObj(S.sel)) S.sel = null;
		syncHistory();
		save();
		refresh(true);
	}
	function undo() { if (hist.undo.length) { hist.redo.push(hist.cur); restore(hist.undo.pop()); } }
	function redo() { if (hist.redo.length) { hist.undo.push(hist.cur); restore(hist.redo.pop()); } }
	function syncHistory() {
		$('ctor-undo').disabled = !hist.undo.length;
		$('ctor-redo').disabled = !hist.redo.length;
	}
	function save() {
		clearTimeout(saveTimer);
		saveTimer = setTimeout(saveNow, 300);
	}
	function saveNow() {
		clearTimeout(saveTimer);
		saveTimer = null;
		{
			try {
				localStorage.setItem(STORE, JSON.stringify({
					v: 1, model: S.model, color: S.color, qty: S.qty, objs: S.objs, zt: S.zt, frame: S.frame, note: S.note || '',
					uploads: S.uploads.filter(function (u) { return u.status === 'ready'; }).map(function (u) {
						return { id: u.id, fileId: u.fileId, name: u.name, ext: u.ext, url: u.url, src: u.remote, w: u.w, h: u.h };
					})
				}));
			} catch (e) { /* приватный режим или нет места — работаем без сохранения */ }
		}
	}
	function load() {
		var data = null;
		try { data = JSON.parse(localStorage.getItem(STORE) || 'null'); } catch (e) { data = null; }
		if (!data || data.v !== 1) return;
		if (C.models.some(function (m) { return m.value === data.model; })) S.model = data.model;
		if (C.colors.some(function (c) { return c.value === data.color; })) S.color = data.color;
		if (data.qty && typeof data.qty === 'object') {
			Object.keys(data.qty).forEach(function (k) { if (C.sizes.indexOf(k) > -1) S.qty[k] = clamp(parseInt(data.qty[k], 10) || 0, 0, 500); });
		}
		var zt = data.zt || data.off;
		if (zt && typeof zt === 'object') {
			Object.keys(zt).forEach(function (k) {
				var o = zt[k];
				if (ZMAP[k] && o) S.zt[k] = { x: +o.x || 0, y: +o.y || 0, rot: clamp(+o.rot || 0, -90, 90), land: !!o.land };
			});
		}
		S.frame = data.frame !== false;
		S.note = typeof data.note === 'string' ? data.note.slice(0, 1000) : '';
		(data.uploads || []).forEach(function (u) {
			if (!u || !u.fileId) return;
			S.uploads.push({ id: u.id, fileId: u.fileId, name: u.name, ext: u.ext, url: u.url, src: u.src, remote: u.src, w: u.w || 0, h: u.h || 0, status: 'ready' });
		});
		var ok = {};
		S.uploads.forEach(function (u) { ok[u.id] = true; });
		Object.keys(S.objs).forEach(function (z) {
			S.objs[z] = ((data.objs || {})[z] || []).filter(function (o) {
				if (o && o.type === 'tpl') return !!(window.PodvalTplApi && window.PodvalTplApi.templates[o.tplId]);
				return o && (o.type === 'text' || ok[o.up]);
			});
		});
		S.uploads.forEach(fixTurned);
	}

	/* Раньше размеры фото брались с сервера без учёта EXIF-поворота: фото с телефона
	   получало перевёрнутые стороны и вставало на макет сплюснутым. Выправляем такие
	   загрузки и их объекты, сохраняя ширину и центр. */
	function fixTurned(u) {
		if (!u.w || !u.h || u.w === u.h || u.ext === 'svg' || !u.src) return;
		var im = new Image();
		im.onload = function () {
			var nw = im.naturalWidth, nh = im.naturalHeight;
			if (!nw || !nh || (nw > nh) === (u.w > u.h)) return;
			var ar0 = u.h / u.w;
			u.w = nw; u.h = nh;
			var ar = nh / nw;
			Object.keys(S.objs).forEach(function (z) {
				S.objs[z].forEach(function (o) {
					if (o.type !== 'image' || o.up !== u.id || Math.abs(o.h / o.w - ar0) > 0.02) return;
					var cy = o.y + o.h / 2;
					o.h = o.w * ar;
					o.y = cy - o.h / 2;
				});
			});
			save();
			refresh(true);
		};
		im.src = u.src;
	}

	/* Предвыбор с карточки товара: #model=…&size=…&color=… */
	/* Вход с карточки шаблона: #tpl=…&st=ключ:значение,…&g_color=…&g_type=…&g_size=…&g_side=…
	   (podval_ctor_tpl_entry_url). Шаблон ставится, когда поднимется его движок (tplBoot). */
	var startTpl = null;
	function prefill() {
		var h = location.hash.replace(/^#/, '');
		if (!h) return;
		var p;
		try { p = new URLSearchParams(h); } catch (e) { return; }
		var key = function (v) { return lower(v).replace(/ё/g, 'е').replace(/[^0-9a-zа-я]+/g, ''); };
		var pick = function (want, list) {
			if (!want) return '';
			for (var i = 0; i < list.length; i++) if (key(list[i]) === key(want)) return list[i];
			return '';
		};
		var m = pick(p.get('model'), C.models.map(function (x) { return x.value; }));
		var c = pick(p.get('color'), C.colors.map(function (x) { return x.value; }));
		var s = pick(p.get('size') || p.get('g_size'), C.sizes);
		// Ключи изделия с карточки шаблона: крой — classic / oversize, цвет — white / black.
		var gt = p.get('g_type');
		if (!m && gt) C.models.some(function (x) { if (x.cut === gt) { m = x.value; return true; } return false; });
		var gc = p.get('g_color');
		if (!c && gc) {
			var want = gc === 'black' ? 'чер' : (gc === 'white' ? 'бел' : '');
			C.colors.some(function (x) { if (want && key(x.value).indexOf(want) === 0) { c = x.value; return true; } return false; });
		}
		if (m) S.model = m;
		if (c) S.color = c;
		if (s) { S.qty = {}; S.qty[s] = 1; }
		var side = p.get('g_side');
		if (side && S.objs[side]) S.zone = side;
		var tid = p.get('tpl');
		if (tid) {
			var st = {};
			(p.get('st') || '').split(',').forEach(function (pair) {
				var kv = pair.split(':');
				if (kv[0] && kv[1]) st[kv[0]] = kv[1];
			});
			startTpl = { id: tid, styles: st };
		}
		try { history.replaceState(null, '', location.pathname + location.search); } catch (e) { /* ignore */ }
	}

	/* ═══════════ объекты ═══════════ */

	function zoneObjs(z) { return S.objs[z || S.zone]; }
	function findObj(id) {
		var found = null;
		Object.keys(S.objs).some(function (z) {
			return S.objs[z].some(function (o) { if (o.id === id) { found = o; return true; } return false; });
		});
		return found;
	}
	function zoneOf(id) {
		var key = null;
		Object.keys(S.objs).some(function (z) { if (S.objs[z].some(function (o) { return o.id === id; })) { key = z; return true; } return false; });
		return key;
	}
	function selObj() { return S.sel ? findObj(S.sel) : null; }
	function upOf(o) {
		if (!o || o.type !== 'image') return null;
		for (var i = 0; i < S.uploads.length; i++) if (S.uploads[i].id === o.up) return S.uploads[i];
		return null;
	}
	function fontOf(o) { return FMAP[o.font] || FONTS[0] || { family: 'Onest', weight: 800 }; }

	/* Размер текста: ширина по самой длинной строке, высота — строки × 1.05. */
	var measureCtx = document.createElement('canvas').getContext('2d');
	function textBox(o) {
		var f = fontOf(o);
		measureCtx.font = f.weight + ' 100px "' + f.family + '"';
		var lines = String(o.text || ' ').split('\n');
		var ls = (o.ls || 0) * 100;
		var w = 1;
		lines.forEach(function (l) { w = Math.max(w, measureCtx.measureText(l || ' ').width + ls * chars(l || ' ').length); });
		return { w: o.fs * w / 100, h: o.fs * lines.length * 1.05 };
	}
	function chars(s) { return Array.from ? Array.from(s) : s.split(''); }
	/* Цвет обводки: свой или контрастный к цвету букв. */
	function strokeOf(o) { return o.sc || strokeFor(o.color); }
	/* Пересчёт размера надписи после правки. Точка привязки — верхний край
	   со стороны выравнивания: левая надпись растёт вправо, правая — влево,
	   центральная — в обе стороны, новые строки — вниз. */
	function reflow(o, zkey) {
		var a = (o.rot || 0) * Math.PI / 180;
		var c = Math.cos(a);
		var s = Math.sin(a);
		var k = o.align === 'left' ? -1 : (o.align === 'right' ? 1 : 0);
		function off() { var lx = k * o.w / 2; var ly = -o.h / 2; return { x: c * lx - s * ly, y: s * lx + c * ly }; }
		var p0 = off();
		var ax = o.x + o.w / 2 + p0.x;
		var ay = o.y + o.h / 2 + p0.y;
		if (o.auto) autoSize(o, zkey); else fitText(o);
		var p1 = off();
		o.x = ax - p1.x - o.w / 2;
		o.y = ay - p1.y - o.h / 2;
	}
	/* Надпись к краю или центру рамки (по габариту с учётом поворота). */
	function alignTo(o, side, zkey) {
		var d = dims(zkey);
		var b = bbox(o);
		if (side === 'left') o.x -= b.x;
		else if (side === 'right') o.x += d.w - (b.x + b.w);
		else o.x += d.w / 2 - (b.x + b.w / 2);
	}
	/* Новая надпись подстраивается под зону, пока её не масштабировали вручную. */
	function autoSize(o, zkey) {
		var d = dims(zkey);
		o.fs = 4;
		var b = textBox(o);
		var k = Math.min(d.w * 0.6 / b.w, d.h * 0.3 / b.h);
		o.fs = Math.round(o.fs * k * 100) / 100 || 1;
		fitText(o);
	}
	function fitText(o, keepCenter) {
		var cx = o.x + o.w / 2;
		var cy = o.y + o.h / 2;
		var b = textBox(o);
		o.w = b.w;
		o.h = b.h;
		if (keepCenter) { o.x = cx - o.w / 2; o.y = cy - o.h / 2; }
	}

	/* Габарит повёрнутого объекта, см. */
	function bbox(o) {
		var a = (o.rot || 0) * Math.PI / 180;
		var c = Math.abs(Math.cos(a));
		var s = Math.abs(Math.sin(a));
		var w = o.w * c + o.h * s;
		var h = o.w * s + o.h * c;
		var cx = o.x + o.w / 2;
		var cy = o.y + o.h / 2;
		return { x: cx - w / 2, y: cy - h / 2, w: w, h: h };
	}
	/* Наименьший формат, в который помещается (с допуском 3%). */
	function formatFor(w, h) {
		for (var i = 0; i < SIZES.length; i++) {
			var f = SIZES[i];
			var a = f.w * 1.03;
			var b = f.h * 1.03;
			if ((w <= a && h <= b) || (w <= b && h <= a)) return f.key;
		}
		return SIZES.length ? SIZES[SIZES.length - 1].key : '';
	}
	function objFormat(o) { var b = bbox(o); return formatFor(b.w, b.h); }
	function zoneFormat(z) { return formatFor(z.cm.w, z.cm.h); }

	/* ── Рамка зоны ──
	   Ориентир размера: её двигают (x, y — сдвиг центра в см по осям изделия),
	   вращают (rot, °) и кладут горизонтально (land). Объекты хранятся в см от
	   левого верхнего угла рамки и двигаются и вращаются вместе с ней.
	   geo — место рамки и ткани (body) на мокапе своего кроя, доли вида. */
	function cut() { return modelDef().cut || 'classic'; }
	function geo(zkey) {
		var z = ZMAP[zkey];
		return (z.geo && (z.geo[cut()] || z.geo.classic)) || { rect: z.rect, body: z.body };
	}
	function zt(zkey) { return S.zt[zkey] || { x: 0, y: 0, rot: 0, land: false }; }
	function dims(zkey) {
		var z = ZMAP[zkey];
		return zt(zkey).land ? { w: z.cm.h, h: z.cm.w } : { w: z.cm.w, h: z.cm.h };
	}
	function unit(zkey) { return geo(zkey).rect.w / ZMAP[zkey].cm.w; }
	function frameGeo(zkey) {
		var g = geo(zkey);
		var s = zt(zkey);
		var u = unit(zkey);
		var d = dims(zkey);
		return { cx: g.rect.x + g.rect.w / 2 + s.x * u, cy: g.rect.y + g.rect.h / 2 + s.y * u, w: d.w * u, h: d.h * u, rot: s.rot || 0, u: u, d: d };
	}
	/* См от угла рамки → доли вида и обратно. */
	function toView(zkey, x, y) {
		var f = frameGeo(zkey);
		var a = f.rot * Math.PI / 180;
		var dx = (x - f.d.w / 2) * f.u;
		var dy = (y - f.d.h / 2) * f.u;
		return { x: f.cx + dx * Math.cos(a) - dy * Math.sin(a), y: f.cy + dx * Math.sin(a) + dy * Math.cos(a) };
	}
	function toLocal(zkey, vx, vy) {
		var f = frameGeo(zkey);
		var a = -f.rot * Math.PI / 180;
		var dx = vx - f.cx;
		var dy = vy - f.cy;
		return { x: (dx * Math.cos(a) - dy * Math.sin(a)) / f.u + f.d.w / 2, y: (dx * Math.sin(a) + dy * Math.cos(a)) / f.u + f.d.h / 2 };
	}
	function movable(zkey) { return !!geo(zkey).body; }
	/* Телефон: рамка закреплена, пока её не открыли «Ещё → Настроить рамку» — иначе
	   её сдвигают случайно, работая с объектом. */
	var frameEdit = false;
	function frameMovable(zkey) { return movable(zkey) && (!isPhone() || frameEdit); }
	function setFrameEdit(on) {
		frameEdit = !!on;
		root.classList.toggle('is-frame-edit', frameEdit);
		if (frameEdit) { S.sel = null; sheet(false); }
		refresh(true);
	}
	function moved(zkey) {
		var s = S.zt[zkey];
		return !!(s && (Math.abs(s.x) > 0.05 || Math.abs(s.y) > 0.05 || s.rot || s.land));
	}
	/* Углы объекта в см от угла рамки. */
	function corners(o) {
		var a = (o.rot || 0) * Math.PI / 180;
		var cx = o.x + o.w / 2;
		var cy = o.y + o.h / 2;
		return [[-1, -1], [1, -1], [1, 1], [-1, 1]].map(function (p) {
			var dx = p[0] * o.w / 2;
			var dy = p[1] * o.h / 2;
			return { x: cx + dx * Math.cos(a) - dy * Math.sin(a), y: cy + dx * Math.sin(a) + dy * Math.cos(a) };
		});
	}
	/* Рамка (с поворотом) не выходит за ткань. */
	function clampZone(zkey) {
		var g = geo(zkey);
		if (!g.body) { delete S.zt[zkey]; return; }
		var s = zt(zkey);
		s.rot = clamp(s.rot || 0, -90, 90);
		S.zt[zkey] = s;
		var f = frameGeo(zkey);
		var a = f.rot * Math.PI / 180;
		var hw = (f.w * Math.abs(Math.cos(a)) + f.h * Math.abs(Math.sin(a))) / 2;
		var hh = (f.w * Math.abs(Math.sin(a)) + f.h * Math.abs(Math.cos(a))) / 2;
		var b = g.body;
		var x0 = b.x + hw;
		var x1 = b.x + b.w - hw;
		var y0 = b.y + hh;
		var y1 = b.y + b.h - hh;
		var cx = x0 > x1 ? b.x + b.w / 2 : clamp(f.cx, x0, x1);
		var cy = y0 > y1 ? b.y + b.h / 2 : clamp(f.cy, y0, y1);
		s.x = (cx - (g.rect.x + g.rect.w / 2)) / f.u;
		s.y = (cy - (g.rect.y + g.rect.h / 2)) / f.u;
	}
	/* Больше самого крупного формата (печатный стол). */
	function maxFormat() { return SIZES[SIZES.length - 1]; }
	function tooBig(o) {
		var f = maxFormat();
		if (!f) return false;
		var b = bbox(o);
		var a = f.w * 1.03;
		var c = f.h * 1.03;
		return !((b.w <= a && b.h <= c) || (b.w <= c && b.h <= a));
	}
	/* За рамкой; со скрытой рамкой — за краем ткани. */
	function isOut(o, zkey) {
		zkey = zkey || S.zone;
		var tol = 0.1;
		var pts = corners(o);
		var g = geo(zkey);
		if (S.frame || !g.body) {
			var d = dims(zkey);
			return pts.some(function (p) { return p.x < -tol || p.y < -tol || p.x > d.w + tol || p.y > d.h + tol; });
		}
		var b = g.body;
		var t2 = tol * unit(zkey);
		return pts.some(function (p) {
			var v = toView(zkey, p.x, p.y);
			return v.x < b.x - t2 || v.y < b.y - t2 || v.x > b.x + b.w + t2 || v.y > b.y + b.h + t2;
		});
	}
	function needsApproval(o, zkey) { return isOut(o, zkey) || tooBig(o); }
	function fmtRank(key) { for (var i = 0; i < SIZES.length; i++) if (SIZES[i].key === key) return i; return -1; }

	/* Разрешение картинки на изделии; 0 — неизвестно (PDF, SVG, PSD). */
	function dpiOf(o) {
		var u = upOf(o);
		if (!u || !u.w || !o.w) return 0;
		return Math.round(u.w / (o.w / 2.54));
	}
	function isLow(o) { var d = dpiOf(o); return d > 0 && d < C.dpiMin; }
	/* До какого коэффициента уменьшить, чтобы стало чётко. */
	function lowFix(o) {
		var d = dpiOf(o);
		if (!d) return null;
		var k = d / C.dpiMin * 0.99;
		var b = bbox(o);
		if (Math.max(b.w, b.h) * k < 5) return { none: true };
		var f = formatFor(b.w * k, b.h * k);
		// Формат тот же (объект крупнее A3) — называем размер в сантиметрах.
		return { k: k, fmt: f !== objFormat(o) ? f : Math.floor(b.w * k) + ' × ' + Math.floor(b.h * k) + ' см' };
	}
	function issues(zkey) {
		var out = false;
		var low = null;
		zoneObjs(zkey).forEach(function (o) {
			if (o.hidden) return;
			if (needsApproval(o, zkey)) out = true;
			if (!low && isLow(o)) low = o;
		});
		return { out: out, low: low };
	}
	function visible(zkey) { return zoneObjs(zkey).filter(function (o) { return !o.hidden; }); }
	function hasPrint() { return ZONES.some(function (z) { return visible(z.key).length > 0; }); }

	/* Новые объекты */
	function addImage(u, zkey) {
		zkey = zkey || S.zone;
		var d = dims(zkey);
		var ar = u.w && u.h ? u.h / u.w : (u.ar || 1);
		var w = d.w * 0.7;
		var h = w * ar;
		if (h > d.h * 0.8) { h = d.h * 0.8; w = h / ar; }
		var o = { id: uid('o'), type: 'image', up: u.id, x: (d.w - w) / 2, y: Math.min((d.h - h) / 2, d.h * 0.08), w: w, h: h, rot: 0 };
		if (zkey === 'left' || zkey === 'right') o.y = (d.h - h) / 2;
		zoneObjs(zkey).push(o);
		S.sel = o.id;
		commit();
		refresh(true);
		if (isPhone()) sheet(false);
	}
	function addText(text) {
		var z = dims(S.zone);
		var st = S.style;
		var o = { id: uid('o'), type: 'text', text: text || t('text.default'), font: st.font, color: st.color, stroke: st.stroke, sc: st.sc || '', ls: st.ls || 0, align: st.align, fs: 4, x: 0, y: 0, w: 1, h: 1, rot: 0, auto: true };
		autoSize(o, S.zone);
		alignTo(o, o.align, S.zone);
		o.y = (S.zone === 'front' || S.zone === 'back') ? z.h * 0.12 : (z.h - o.h) / 2;
		if (S.zone === 'front' || S.zone === 'back') {
			var below = 0;
			zoneObjs().forEach(function (p) { if (!p.hidden) below = Math.max(below, bbox(p).y + bbox(p).h); });
			if (below && below + 1 + o.h <= z.h) o.y = below + 1;
		}
		zoneObjs().push(o);
		S.sel = o.id;
		commit();
		refresh(true);
		return o;
	}

	/* ═══════════ геометрия вида ═══════════ */

	var G = { size: 0, left: 0, top: 0, zx: 0, zy: 0, zw: 0, zh: 0, ppc: 1 };
	var view = $('ctor-view');
	var canvas = $('ctor-canvas');

	function colorDef() {
		for (var i = 0; i < C.colors.length; i++) if (C.colors[i].value === S.color) return C.colors[i];
		return { value: '', hex: '#ffffff', light: true };
	}
	function isBlack(c) { return /^#1[0-9a-f]1[0-9a-f]1[0-9a-f]$/i.test(c.hex) || /ч[её]рн/.test(lower(c.value)); }

	/* Остальные виды того же кроя и тона — заранее, чтобы при смене зоны не мелькал старый мокап. */
	var preloaded = {};
	function preload(c, tone) {
		var set = ((C.images[c] || {})[tone]) || {};
		Object.keys(set).forEach(function (v) {
			if (preloaded[set[v]]) return;
			preloaded[set[v]] = new Image();
			preloaded[set[v]].src = set[v];
		});
	}
	/* Мокап под крой и тон ткани; цвета, кроме чёрного, — умножением по белому. */
	function garmentSrc(z, c) {
		var set = C.images[cut()] || C.images.classic || {};
		var tone = isBlack(c) && set.black ? 'black' : 'white';
		if (!set[tone]) tone = set.white ? 'white' : 'black';
		return { tone: tone, src: (set[tone] || {})[z.view] || '' };
	}

	function layout() {
		var z = ZMAP[S.zone];
		var W = canvas.clientWidth;
		var H = canvas.clientHeight;
		var base = Math.min(W, H);
		var k = (z.zoom || 1) * S.zoom;
		var size = base * k;
		var left = (W - size) / 2;
		var top = (H - size) / 2;
		var g = geo(S.zone);
		if (k > 1) {
			left = W / 2 - (g.rect.x + g.rect.w / 2) * size;
			top = H / 2 - (g.rect.y + g.rect.h / 2) * size;
		}
		// Телефон, открыта шторка: рамка целиком в видимой полосе над шторкой.
		var vis = sheetVisible();
		if (vis) {
			var f0 = frameGeo(S.zone);
			var a0 = f0.rot * Math.PI / 180;
			var bw = Math.abs(f0.w * Math.cos(a0)) + Math.abs(f0.h * Math.sin(a0));
			var bh = Math.abs(f0.w * Math.sin(a0)) + Math.abs(f0.h * Math.cos(a0));
			// Настройки шаблона: в полосе над шторкой — сам шаблон, а не вся рамка.
			var to = S.panel === 'tpl' ? tplObj() : null;
			if (to && zoneOf(to.id) === S.zone && !to.hidden) {
				var pv = corners(to).map(function (c) { return toView(S.zone, c.x, c.y); });
				var xs0 = pv.map(function (q) { return q.x; }), ys0 = pv.map(function (q) { return q.y; });
				var x0 = Math.min.apply(null, xs0), x1 = Math.max.apply(null, xs0), y0 = Math.min.apply(null, ys0), y1 = Math.max.apply(null, ys0);
				bw = Math.max(x1 - x0, f0.w * 0.3); bh = Math.max(y1 - y0, f0.h * 0.15);
				f0 = { cx: (x0 + x1) / 2, cy: (y0 + y1) / 2 };
			}
			// Сверху место под подпись рамки, снизу — небольшой зазор до шторки.
			var pad = 14, padTop = 34;
			size = clamp(Math.min((W - pad * 2) / bw, (vis - padTop - pad) / bh), base * 0.5, base * 4);
			left = W / 2 - f0.cx * size;
			top = padTop + (vis - padTop - pad) / 2 - f0.cy * size;
		}
		G.size = size; G.left = left; G.top = top;
		var f = frameGeo(S.zone);
		G.zw = f.w * size; G.zh = f.h * size;
		G.zx = f.cx * size - G.zw / 2; G.zy = f.cy * size - G.zh / 2;
		G.ppc = f.u * size;
		G.rot = f.rot;
		// По свойствам, а не cssText: анимация шторки держит на виде transform.
		view.style.left = left + 'px';
		view.style.top = top + 'px';
		view.style.width = size + 'px';
		view.style.height = size + 'px';
		var zone = $('ctor-zone');
		zone.style.cssText = 'left:' + G.zx + 'px;top:' + G.zy + 'px;width:' + G.zw + 'px;height:' + G.zh + 'px' + (f.rot ? ';transform:rotate(' + f.rot + 'deg)' : '');
		zone.classList.toggle('is-small', G.zw < 150 || G.zh < 150);
		zone.classList.toggle('is-off', !S.frame);
		zone.classList.toggle('is-movable', S.frame && frameMovable(S.zone));
		var zf = root.querySelector('[data-zoom-fit]');
		if (zf) zf.hidden = !(S.zoom > 1.01) || !!vis;
	}

	function paintGarment() {
		var z = ZMAP[S.zone];
		var c = colorDef();
		var src = garmentSrc(z, c);
		var tone = src.tone;
		src = src.src;
		preload(cut(), tone);
		var img = $('ctor-img');
		if (img.getAttribute('src') !== src) img.src = src;
		var tint = $('ctor-tint');
		var needTint = tone === 'white' && lower(c.hex) !== '#ffffff';
		tint.hidden = !needTint;
		if (needTint) {
			tint.style.background = c.hex;
			tint.style.webkitMaskImage = tint.style.maskImage = 'url("' + src + '")';
		}
		view.classList.toggle('is-mirror', !!z.mirror);
		view.classList.toggle('is-light', !!c.light);
		var lab = $('ctor-zone-label');
		var mv = frameMovable(S.zone);
		var d = dims(S.zone);
		var land = zt(S.zone).land;
		var btn = function (attr, icon, label) { return '<button type="button" class="ctor-zone__btn" ' + attr + ' aria-label="' + esc(label) + '" title="' + esc(label) + '">' + ic(icon) + '</button>'; };
		lab.innerHTML = (mv ? '<span class="ctor-zone__grip" data-zone-drag title="' + esc(t('zone_move')) + '">' + ic('move') : '<span class="ctor-zone__grip">')
			+ '<span class="ctor-zone__full">' + esc(t('zone_label', zoneFormat(z), d.w, d.h)) + '</span><span class="ctor-zone__short" aria-hidden="true">' + esc(zoneFormat(z)) + '</span></span>'
			+ (mv ? btn('data-zone-land', 'orient', t(land ? 'zone_port' : 'zone_land')) : '')
			+ (mv && moved(S.zone) ? btn('data-zone-reset', 'refresh', t('zone_reset')) : '')
			+ (frameEdit && isPhone() ? '<button type="button" class="ctor-zone__done" data-zone-done>' + ic('check') + esc(t('zone_done')) + '</button>' : '');
		lab.classList.toggle('is-movable', mv);
		$('ctor-zone-rot').hidden = !mv || !S.frame;
		renderHint();
		var fb = $('ctor-frame');
		if (fb) {
			fb.setAttribute('aria-pressed', String(S.frame));
			fb.setAttribute('aria-label', t(S.frame ? 'frame_hide' : 'frame_show'));
			fb.title = t(S.frame ? 'frame_hide' : 'frame_show');
		}
	}

	/* ═══════════ сцена ═══════════ */

	var objEls = {};

	function placeObj(o, el) {
		el = el || objEls[o.id];
		if (!el) return;
		el.style.left = o.x * G.ppc + 'px';
		el.style.top = o.y * G.ppc + 'px';
		el.style.width = o.w * G.ppc + 'px';
		el.style.height = o.h * G.ppc + 'px';
		el.style.transform = o.rot ? 'rotate(' + o.rot + 'deg)' : '';
		if (o.type === 'tpl' && tplSrc) {
			var ti = el.querySelector('img');
			if (!ti) { el.innerHTML = '<img alt="" draggable="false">'; ti = el.firstChild; }
			if (ti.getAttribute('src') !== tplSrc) ti.src = tplSrc;
		}
		if (o.type === 'image') {
			var im = el.querySelector('img');
			var src = srcOf(o);
			if (im && src && im.getAttribute('src') !== src) im.src = src;
		}
		if (o.type === 'text') {
			var span = el.firstChild;
			var f = fontOf(o);
			span.style.font = f.weight + ' ' + o.fs * G.ppc + 'px/1.05 "' + f.family + '"';
			span.style.color = o.color;
			span.style.textAlign = o.align;
			span.style.letterSpacing = o.ls ? o.ls + 'em' : '';
			span.style.webkitTextStroke = o.stroke ? Math.max(1, o.fs * G.ppc * 0.16) + 'px ' + strokeOf(o) : '';
			span.style.paintOrder = o.stroke ? 'stroke fill' : '';
			if (span.textContent !== o.text) span.textContent = o.text;
		}
	}
	function strokeFor(hex) {
		var h = hex.replace('#', '');
		var r = parseInt(h.substr(0, 2), 16);
		var g = parseInt(h.substr(2, 2), 16);
		var b = parseInt(h.substr(4, 2), 16);
		return (r * 299 + g * 587 + b * 114) / 1000 > 140 ? '#121212' : '#ffffff';
	}

	function renderObjs() {
		var host = $('ctor-objs');
		var list = zoneObjs();
		var keep = {};
		list.forEach(function (o) {
			keep[o.id] = true;
			var el = objEls[o.id];
			if (!el || el.parentNode !== host) {
				el = document.createElement('div');
				el.className = 'ctor-obj';
				el.dataset.id = o.id;
				if (o.type === 'text') {
					el.innerHTML = '<div class="ctor-obj__text"></div>';
				} else if (o.type === 'tpl') {
					el.innerHTML = tplSrc ? '<img alt="" draggable="false" src="' + esc(tplSrc) + '">' : '<div class="ctor-obj__ph pp-tex-concrete">' + esc(t('tpl.loading')) + '</div>';
				} else {
					var u = upOf(o);
					if (u && u.src) {
						var img = document.createElement('img');
						img.alt = '';
						img.draggable = false;
						img.src = u.src;
						el.appendChild(img);
					} else {
						el.innerHTML = '<div class="ctor-obj__ph pp-tex-concrete">' + esc(u ? u.name : '') + '</div>';
					}
				}
				objEls[o.id] = el;
			}
			el.hidden = !!o.hidden;
			el.classList.toggle('is-locked', !!o.locked);
			el.setAttribute('aria-label', objName(o));
			host.appendChild(el);
			placeObj(o, el);
		});
		Object.keys(objEls).forEach(function (id) {
			if (!keep[id]) { if (objEls[id].parentNode) objEls[id].parentNode.removeChild(objEls[id]); delete objEls[id]; }
		});
	}

	/* Меню «Ещё» у панели объекта (телефон). */
	function objMore(force) {
		var m = $('ctor-objmore');
		var b = root.querySelector('[data-act="more"]');
		if (!m) return;
		var open = typeof force === 'boolean' ? force : m.hidden;
		m.hidden = !open;
		if (b) b.setAttribute('aria-expanded', String(open));
	}
	var moreFor = null;
	function placeSel() {
		var o = selObj();
		var sel = $('ctor-sel');
		var bar = $('ctor-objbar');
		if (moreFor !== S.sel) { objMore(false); moreFor = S.sel; }
		if (!o || zoneOf(o.id) !== S.zone || o.hidden) { sel.hidden = true; bar.hidden = true; $('ctor-zone-label').classList.remove('is-under'); return; }
		sel.hidden = false;
		sel.classList.toggle('is-locked', !!o.locked);
		// Формат и размер над объектом — только пока его тянут; в покое они в «Слоях».
		var sizing = !!drag && (drag.mode === 'size' || drag.mode === 'pinch');
		sel.classList.toggle('is-sizing', sizing);
		sel.style.left = o.x * G.ppc + 'px';
		sel.style.top = o.y * G.ppc + 'px';
		sel.style.width = o.w * G.ppc + 'px';
		sel.style.height = o.h * G.ppc + 'px';
		sel.style.transform = o.rot ? 'rotate(' + o.rot + 'deg)' : '';
		var b = bbox(o);
		var chip = $('ctor-sel-size');
		chip.innerHTML = '<b>' + esc(objFormat(o)) + '</b>' + num(b.w) + ' × ' + num(b.h) + ' см';
		var tr = (o.rot || 0) + (G.rot || 0);
		chip.style.transform = 'translateX(-50%)' + (tr ? ' rotate(' + -tr + 'deg)' : '');
		// Размер объекта у верхнего края рамки ложится на её подпись — подпись на это время прячем.
		var lab = $('ctor-zone-label');
		var ty = b.y * G.ppc;
		var cx = (b.x + b.w / 2) * G.ppc;
		var half = chip.offsetWidth / 2 + 4;
		lab.classList.toggle('is-under', sizing && ty < 40 && ty > -70 && cx - half < lab.offsetWidth && cx + half > 0);
		bar.hidden = false;
		// Панель действий — над объектом в координатах холста (рамка может быть повёрнута).
		var pts = corners(o).map(function (c) { var v = toView(S.zone, c.x, c.y); return { x: G.left + v.x * G.size, y: G.top + v.y * G.size }; });
		var xs = pts.map(function (q) { return q.x; });
		var ys = pts.map(function (q) { return q.y; });
		var cx = (Math.min.apply(null, xs) + Math.max.apply(null, xs)) / 2;
		var top = Math.min.apply(null, ys) - 104;
		if (top < 4) top = Math.max.apply(null, ys) + 56;
		bar.style.left = clamp(cx, 160, canvas.clientWidth - 160) + 'px';
		bar.style.top = clamp(top, 4, canvas.clientHeight - 48) + 'px';
		bar.querySelectorAll('[data-act]').forEach(function (btn) {
			var a = btn.dataset.act;
			var list = zoneObjs();
			var i = list.indexOf(o);
			btn.disabled = (a === 'up' && i === list.length - 1) || (a === 'down' && i === 0) || (o.locked && a !== 'duplicate' && a !== 'delete') || (a === 'duplicate' && o.type === 'tpl');
		});
	}

	function renderZones() {
		$('ctor-zones').innerHTML = ZONES.map(function (z) {
			var used = visible(z.key).length > 0;
			var dot = used ? '<span class="pp-zone__dot" aria-label="есть печать"></span>' : '';
			// Цена — подсказка до печати: на занятой стороне её заменяет точка, сумма — в итоге.
			var ex = used ? 0 : zoneExtra(z.key);
			var mark = ex === 'incl' ? '<span class="ctor-zt__px">' + esc(t('zone_incl')) + '</span>' : (ex > 0.001 ? '<span class="ctor-zt__px" aria-label="' + esc(t('zone_extra_a')) + '">+' + money(ex) + '</span>' : '');
			var short = t('zones_short.' + z.key);
			var name = short ? '<span class="ctor-zt__full">' + esc(z.label) + '</span><span class="ctor-zt__short" aria-hidden="true">' + esc(short) + '</span>' : '<span>' + esc(z.label) + '</span>';
			return '<button type="button" class="pp-zone" role="tab" data-zone="' + z.key + '" aria-selected="' + (z.key === S.zone) + '"><span class="ctor-zt__name">' + name + dot + '</span>' + mark + '</button>';
		}).join('');
		currencyRefresh();
	}
	/* Сколько добавит печать на зоне за штуку (по первому выбранному размеру):
	   'incl' — нанесение уже в цене изделия, число — доплата, 0 — без доплаты.
	   В цене — перед, а если печать только на спине, то спина. */
	function zoneExtra(zkey) {
		var size = C.sizes.filter(function (s) { return S.qty[s]; })[0] || (sizeAvailable('M') ? 'M' : C.sizes.filter(sizeAvailable)[0]);
		if (!size) return 0;
		var base = variation(size, 'front', false);
		if (!base) return 0;
		var f = visible('front').length > 0;
		var b = visible('back').length > 0;
		if (zkey === 'front' || zkey === 'back') {
			var mainSide = !f && b ? 'back' : 'front';
			if (zkey === mainSide) return 'incl';
			var both = variation(size, 'both', false);
			return both ? both.price - base.price : 0;
		}
		var other = zkey === 'left' ? 'right' : 'left';
		if (visible(other).length && !visible(zkey).length) return C.sleeveExtra;
		var sl = variation(size, 'front', true);
		return sl ? sl.price - base.price : 0;
	}

	function renderStatus() {
		var box = $('ctor-status');
		var list = visible();
		var is = issues();
		var zoneEl = $('ctor-zone');
		zoneEl.classList.toggle('is-out', is.out);
		if (!list.length) { box.innerHTML = ''; return; }
		// Предупреждение — кнопка: свёрнутое пояснение раскрывается по нажатию.
		// Выход за рамку — не ошибка, а пометка для дизайнера: нейтральный значок.
		// Жёлтый — только низкое разрешение (реальный риск качества). На телефоне — короткая подпись.
		var warn = function (text, short, info) { return '<button type="button" class="pp-status ' + (info ? 'ctor-status--info' : 'pp-status--warning') + ' ctor-status__btn" data-issues aria-expanded="' + issueOpen + '" aria-controls="ctor-toasts" title="' + esc(t('status.more')) + '">' + ic(info ? 'info' : 'warning') + '<span class="ctor-st__full">' + esc(text) + '</span><span class="ctor-st__short" aria-hidden="true">' + esc(short) + '</span></button>'; };
		if (is.out) box.innerHTML = warn(t('status.out'), t('status.out_s'), true);
		else if (is.low) box.innerHTML = warn(t('status.low', objFormat(is.low)), t('status.low_s', objFormat(is.low)), false);
		else box.innerHTML = '<span class="pp-status">' + ic('check') + esc(t('status.ok')) + '</span>';
	}

	/* Тосты: проблемы выбранного объекта + разовые (ошибки). */
	var flash = null;
	var flashTimer = null;
	function toast(kind, title, body, action, act) {
		flash = { kind: kind, title: title, body: body, action: action, act: act };
		clearTimeout(flashTimer);
		flashTimer = setTimeout(function () { flash = null; renderToasts(); }, 8000);
		renderToasts();
	}
	function toastHtml(kind, title, body, action, act, close) {
		return '<div class="pp-toast pp-toast--' + kind + (close ? ' ctor-toast--x' : '') + '" role="' + (kind === 'danger' ? 'alert' : 'status') + '"><span class="pp-toast__icon">' + ic(kind === 'info' ? 'info' : 'warning') + '</span><div class="pp-toast__body"><b>' + esc(title) + '</b>' + esc(body) + (action ? ' <button type="button" class="pp-toast__action" data-toast="' + act + '">' + esc(action) + '</button>' : '') + '</div>'
			+ (close ? '<button type="button" class="ctor-toast__x" data-issues-x aria-label="' + esc(t('status.hide')) + '">' + ic('close') + '</button>' : '') + '</div>';
	}
	/* Проблемы объекта (за рамкой, мало пикселей) показываются один раз и через несколько секунд
	   сворачиваются в значок статуса над холстом; нажатие на значок раскрывает их снова.
	   На телефоне сами не всплывают: тост закрывал бы холст и панель действий —
	   там только значок сверху, пояснение по нажатию. */
	var issueSeen = {};
	var issueOpen = false;
	var issueTimer = null;
	var issueKeys = [];
	function issuesFold() {
		clearTimeout(issueTimer);
		issueTimer = null;
		issueKeys.forEach(function (k) { issueSeen[k] = true; });
		issueKeys = [];
		issueOpen = false;
		renderToasts();
		renderStatus();
	}
	function renderToasts() {
		var html = '';
		var o = selObj();
		var found = [];
		var add = function (key, kind, title, body, action, act) { found.push({ key: o.id + ':' + key, html: toastHtml(kind, title, body, action, act, true) }); };
		if (o && zoneOf(o.id) === S.zone && !o.hidden) {
			if (tooBig(o)) {
				var mf = maxFormat().key;
				add('big', 'warning', t('toast.big_t', mf), t('toast.out'), t('toast.big_a', mf), 'fitfmt');
			} else if (isOut(o)) {
				if (S.frame || !movable(S.zone)) add('out', 'info', t('toast.out_t', zoneFormat(ZMAP[S.zone])), t('toast.out'), t('toast.out_a'), 'fit');
				else add('edge', 'info', t('toast.edge_t'), t('toast.out'), '', '');
			}
			if (BG_TOAST && o.type === 'image' && !o.nobg && !o.bgSet) {
				var bi = bgInfo[o.up];
				if (!bi) analyzeBg(upOf(o));
				else if (bi.solid) html += toastHtml('warning', t('bg.toast_t'), t('bg.toast'), t('bg.toast_a'), 'nobg');
			}
			if (isLow(o)) {
				var u = upOf(o);
				var fix = lowFix(o);
				if (fix && fix.none) add('low', 'warning', t('toast.low_t', u.w, u.h), t('toast.low_none'), '', '');
				else if (fix) add('low', 'warning', t('toast.low_t', u.w, u.h), t('toast.low', objFormat(o), fix.fmt), t('toast.low_a', fix.fmt), 'shrink');
			}
		}
		var shown = found.filter(function (f) { return issueOpen || (!isPhone() && !issueSeen[f.key]); });
		shown.forEach(function (f) { if (issueKeys.indexOf(f.key) < 0) issueKeys.push(f.key); });
		if (!shown.length) { issueOpen = false; clearTimeout(issueTimer); issueTimer = null; }
		else if (!issueTimer) issueTimer = setTimeout(issuesFold, 6000);
		html += shown.map(function (f) { return f.html; }).join('');
		if (flash) html += toastHtml(flash.kind, flash.title, flash.body, flash.action, flash.act);
		$('ctor-toasts').innerHTML = html;
	}

	function renderBusy() {
		var busy = $('ctor-busy');
		var up = S.uploads.filter(function (u) { return u.status === 'loading' && u.zone === S.zone; })[0];
		var empty = !visible().length;
		$('ctor-drop').hidden = !empty || !!up;
		var start = $('ctor-start');
		if (start) {
			start.hidden = !empty || !!up || sheetOpen();
			/* Шаблоны печатаются на груди или спине — на рукаве эту кнопку не предлагаем. */
			var stpl = start.querySelector('[data-start="templates"]');
			if (stpl) stpl.hidden = isSleeve(S.zone);
		}
		busy.hidden = !up || !empty;
		if (up && empty) {
			var p = Math.round((up.progress || 0) * 100);
			busy.innerHTML = '<b>' + esc(t('upload.loading')) + '</b><span class="pp-progress" role="progressbar" aria-valuenow="' + p + '" aria-valuemin="0" aria-valuemax="100"><i style="--p:' + (p / 100) + '"></i></span>';
		}
	}

	function renderStage() {
		layout();
		paintGarment();
		renderObjs();
		renderBusy();
		placeSel();
		renderStatus();
		renderToasts();
	}

	function renderColors() {
		var box = $('ctor-colors');
		if (!C.colors.length) { box.hidden = true; return; }
		var legend = box.querySelector('legend').outerHTML;
		box.innerHTML = legend + colorsHtml('ctor-color');
		syncColorDot();
	}
	function colorsHtml(name) {
		return C.colors.map(function (c) {
			return '<label class="pp-swatch" style="--swatch:' + esc(c.hex) + '"><input type="radio" name="' + name + '" value="' + esc(c.value) + '"' + (c.value === S.color ? ' checked' : '') + '><span class="pp-swatch__dot"></span>' + esc(c.value) + '</label>';
		}).join('');
	}
	/* Точка текущего цвета на кнопке «Изделие» (телефон). */
	function syncColorDot() {
		var dot = root.querySelector('.ctor-mnav__dot');
		var c = C.colors.filter(function (x) { return x.value === S.color; })[0];
		if (dot) { dot.hidden = !c; if (c) dot.style.setProperty('--swatch', c.hex); }
	}

	/* ═══════════ цена ═══════════ */

	function sideKey() {
		var f = visible('front').length > 0;
		var b = visible('back').length > 0;
		return f && b ? 'both' : (b ? 'back' : 'front');
	}
	function isSleeve(z) { return z === 'left' || z === 'right'; }
	function sleeveCount() { return (visible('left').length ? 1 : 0) + (visible('right').length ? 1 : 0); }
	function variation(size, side, sleeveYes) {
		var sv = C.side[side];
		var sl = C.sleeve[sleeveYes ? 'yes' : 'no'];
		for (var i = 0; i < C.variations.length; i++) {
			var v = C.variations[i];
			if (v.model !== S.model || v.size !== size) continue;
			if (v.side && sv && v.side !== sv) continue;
			if (v.sleeve && sl && v.sleeve !== sl) continue;
			if (v.color && S.color && v.color !== S.color) continue;
			return v;
		}
		return null;
	}
	function sizeAvailable(size) {
		var v = variation(size, 'front', false);
		return !!(v && v.stock);
	}
	function totalQty() { return Object.keys(S.qty).reduce(function (s, k) { return s + (S.qty[k] || 0); }, 0); }
	function modelDef() {
		for (var i = 0; i < C.models.length; i++) if (C.models[i].value === S.model) return C.models[i];
		return C.models[0] || { label: '', noun: C.productName, from: 0 };
	}

	function quote() {
		var side = sideKey();
		var sl = sleeveCount();
		var q = { base: 0, second: 0, sleeve: 0, total: 0, n: 0, ok: true };
		Object.keys(S.qty).forEach(function (size) {
			var n = S.qty[size] || 0;
			if (!n) return;
			var b = variation(size, 'front', false);
			var s0 = variation(size, side, false);
			var s1 = variation(size, side, sl > 0);
			if (!b || !s1) { q.ok = false; return; }
			var unit = s1.price + (sl >= 2 ? C.sleeveExtra : 0);
			q.n += n;
			q.base += b.price * n;
			q.second += ((s0 || b).price - b.price) * n;
			q.sleeve += (unit - (s0 || b).price) * n;
			q.total += unit * n;
		});
		return q;
	}

	/* Плашка изделия на телефоне: кружок цвета + «M · чёрная» или «Выберите размер». */
	function renderProductPill(n) {
		var txt = $('ctor-mprod');
		if (!txt) return;
		var pill = txt.parentNode;
		var c = colorDef();
		var sizes = C.sizes.filter(function (s) { return S.qty[s]; });
		var label = !n ? t('m_size') : (sizes.length === 1 ? sizes[0] + (S.qty[sizes[0]] > 1 ? ' ×' + S.qty[sizes[0]] : '') : sizes.join(', ') + ' ×' + n);
		txt.textContent = label + (S.color ? ' · ' + colorWord() : '');
		pill.classList.toggle('is-need', !n);
		pill.style.setProperty('--swatch', c.hex || '#fff');
	}

	function colorWord() {
		var w = lower(S.color);
		if (!w) return '';
		return w.replace(/ый$/, 'ая').replace(/ий$/, 'яя').replace(/ой$/, 'ая');
	}

	function renderSummary() {
		var m = modelDef();
		$('ctor-sum-title').textContent = m.noun + (S.color ? ', ' + colorWord() : '');
		var parts = [];
		var sizes = C.sizes.filter(function (s) { return S.qty[s]; }).map(function (s) { return s + ' ×' + S.qty[s]; });
		if (sizes.length) parts.push(sizes.join(', '));
		var zones = [];
		ZONES.forEach(function (z) {
			var list = visible(z.key);
			if (!list.length) return;
			var best = '';
			list.forEach(function (o) { var f = objFormat(o); if (fmtRank(f) > fmtRank(best)) best = f; });
			zones.push(lower(z.label) + ' ' + best);
		});
		var loading = S.uploads.some(function (u) { return u.status === 'loading'; });
		if (zones.length) parts.push(zones.join(' · '));
		else if (loading) parts.push(t('summary.loading'));
		else parts.push(t('summary.none'));
		var anyOut = ZONES.some(function (z) { return issues(z.key).out; });
		var anyLow = ZONES.some(function (z) { return !!issues(z.key).low; });
		if (zones.length && anyOut) parts.push(t('summary.out'));
		else if (zones.length && anyLow) parts.push(t('summary.quality'));
		$('ctor-sum-meta').textContent = parts.join(' · ');

		var q = quote();
		var price = $('ctor-price');
		var print = hasPrint();
		if (!q.n) {
			price.innerHTML = '<span class="pp-price__from">' + esc(t('summary.from')) + '</span>' + money(m.from || 0);
		} else {
			price.innerHTML = (print ? '' : '<span class="pp-price__from">' + esc(t('summary.from')) + '</span>') + money(q.total);
		}

		var rows = [];
		if (q.n) {
			rows.push([t('summary.item', m.noun, q.n), q.base]);
			if (q.second > 0.001) rows.push([t('summary.second', q.n), q.second]);
			if (q.sleeve > 0.001) rows.push([t('summary.sleeve', q.n * sleeveCount()), q.sleeve]);
		}
		$('ctor-breakdown').innerHTML = '<dl class="pp-breakdown">' + rows.map(function (r) {
			return '<div><dt>' + esc(r[0]) + '</dt><dd>' + money(r[1]) + '</dd></div>';
		}).join('') + '<div class="is-total"><dt>' + esc(t('summary.sum', q.n)) + '</dt><dd><span class="pp-price pp-price--s">' + money(q.total) + '</span></dd></div></dl><p class="pp-small pp-muted">' + esc(t('summary.incl')) + '</p>';

		var btn = $('ctor-cart');
		var why = !print ? t('summary.need') : (loading ? t('summary.wait') : (!q.n ? t('summary.need_qty') : ''));
		// Телефон: без размера кнопка не серая — по нажатию откроется «Изделие».
		var phoneSize = isPhone() && print && !loading && !q.n;
		btn.disabled = busyCart || (!!why && !phoneSize) || (!q.ok && !phoneSize);
		btn.title = why;
		// Телефон: пока принта нет, главная кнопка — «Добавить», корзина спрятана.
		root.classList.toggle('is-noprint', !print);
		renderProductPill(q.n);
		currencyRefresh();
		renderZones();
	}

	/* ═══════════ панели ═══════════ */

	function pane(name) { return root.querySelector('.ctor-panel__pane[data-pane="' + name + '"]'); }

	/* ═══════════ телефон: панели в шторке снизу ═══════════ */
	var phoneMq = window.matchMedia ? window.matchMedia('(max-width: 767px)') : null;
	var DESIGN = ['design', 'upload', 'text', 'templates', 'tpl', 'layers'];
	var SCRIM = ['design', 'product', 'help'];
	function isPhone() { return !!(phoneMq && phoneMq.matches); }
	function sheetOpen() { return root.classList.contains('is-sheet'); }
	/* Две высоты шторки: низкая (по умолчанию) оставляет футболку видимой,
	   высокая — свайпом вверх или тапом по ручке, когда нужно больше настроек. */
	var sheetHigh = false;
	var dockEl = $('ctor-dock');
	function cssPx(name) { return parseFloat(root.style.getPropertyValue(name)) || 0; }
	function dockHeight() {
		var vh = cssPx('--ctor-vh') || window.innerHeight;
		var high = vh - Math.max(cssPx('--ctor-sum') - cssPx('--ctor-kb'), 0) - 56;
		// Настройкам шаблона чуть больше места: шаблон над шторкой всё равно приближен.
		return Math.max(160, Math.round(sheetHigh ? high : Math.min(high, vh * (S.panel === 'tpl' ? 0.5 : 0.42))));
	}
	function sizeDock() {
		if (!dockEl) return;
		dockEl.style.height = isPhone() && sheetOpen() ? dockHeight() + 'px' : '';
	}
	/* Высота полосы холста над открытой шторкой (px от верха холста) или 0. */
	function sheetVisible() {
		if (!isPhone() || !sheetOpen() || !dockEl) return 0;
		var top = window.innerHeight - Math.max(cssPx('--ctor-sum'), cssPx('--ctor-kb')) - dockHeight();
		var h = top - canvas.getBoundingClientRect().top;
		return h >= 90 ? h : 0;
	}
	/* Плавный переход вида (FLIP): после пересчёта раскладки вид стартует с прежнего места. */
	var flipTimer = null;
	function stageAnim() {
		var s0 = G.size, l0 = G.left, t0 = G.top;
		renderStage();
		if (!isPhone() || !s0 || (Math.abs(s0 - G.size) < 1 && Math.abs(l0 - G.left) < 1 && Math.abs(t0 - G.top) < 1)) return;
		if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
		view.style.transition = 'none';
		view.style.transformOrigin = '0 0';
		view.style.transform = 'translate(' + (l0 - G.left) + 'px,' + (t0 - G.top) + 'px) scale(' + (s0 / G.size) + ')';
		void view.offsetWidth;
		view.style.transition = 'transform .22s ease';
		view.style.transform = '';
		clearTimeout(flipTimer);
		flipTimer = setTimeout(function () { view.style.transition = ''; view.style.transformOrigin = ''; }, 260);
	}
	function sheet(open) {
		var was = sheetOpen();
		if (!open && root.classList.contains('is-ltfull')) ltFull(false);
		root.classList.toggle('is-sheet', !!open);
		if (!open || !was) { sheetHigh = false; root.classList.remove('is-sheet-hi'); }
		syncSumHeight();
		sizeDock();
		syncMnav();
		if (was !== !!open) stageAnim();
	}
	function setHigh(on) {
		if (!sheetOpen() || sheetHigh === !!on) return;
		sheetHigh = !!on;
		root.classList.toggle('is-sheet-hi', sheetHigh);
		sizeDock();
		syncMnav();
		stageAnim();
	}
	/* Шторка и всплывающие окна стоят над нижней строкой: её высота — в --ctor-sum. */
	function syncSumHeight() {
		var sum = root.querySelector('.ctor-summary');
		if (sum) root.style.setProperty('--ctor-sum', sum.offsetHeight + 'px');
	}
	function inGroup(name) { return name === S.panel || (name === 'design' && DESIGN.indexOf(S.panel) > -1); }
	/* «Дизайн» открывает разводящую шторку — в ней видно, что можно загрузить
	   картинку, добавить текст или взять шаблон. Возвращает в раздел, только
	   если там остались настройки того, что уже на изделии: шаблон или выбранные
	   текст и картинка. Свернул посмотреть превью — и снова в настройках шаблона.
	   Повторное нажатие сворачивает. */
	var lastDesign = '';
	function designResume() {
		if (lastDesign === 'tpl' && tplObj()) return 'tpl';
		var o = selObj();
		if (o && o.type !== 'tpl' && lastDesign === (o.type === 'text' ? 'text' : 'upload')) return lastDesign;
		return 'design';
	}
	function toggleSheet(name) {
		if (sheetOpen() && inGroup(name)) { sheet(false); return; }
		setPanel(name === 'design' ? designResume() : name);
		sheet(true);
	}
	function syncMnav() {
		var open = sheetOpen();
		root.querySelectorAll('[data-msheet]').forEach(function (b) {
			b.setAttribute('aria-expanded', String(open && inGroup(b.dataset.panel)));
		});
		root.classList.toggle('is-sub', DESIGN.indexOf(S.panel) > 0);
		// Низкая шторка без затемнения: футболку видно в цвете.
		root.classList.toggle('is-scrim', open && sheetHigh && SCRIM.indexOf(S.panel) > -1);
	}
	if (phoneMq && phoneMq.addEventListener) {
		phoneMq.addEventListener('change', function () {
			if (!isPhone()) { sheet(false); if (S.panel === 'design') setPanel('upload'); }
		});
	}
	/* Экранная клавиатура: шторка встаёт над ней (visualViewport). */
	if (window.visualViewport) {
		var vv = window.visualViewport;
		var syncKb = function () {
			var kb = Math.max(0, window.innerHeight - vv.height - vv.offsetTop);
			root.style.setProperty('--ctor-kb', Math.round(kb) + 'px');
			root.style.setProperty('--ctor-vh', Math.round(vv.height) + 'px');
			// Клавиатура меняет место под шторкой — подогнать после того, как она встанет.
			if (sheetOpen()) { sizeDock(); clearTimeout(kbTimer); kbTimer = setTimeout(stageAnim, 150); }
		};
		var kbTimer = null;
		vv.addEventListener('resize', syncKb);
		vv.addEventListener('scroll', syncKb);
		syncKb();
	}
	/* Свайп вниз по шапке шторки сворачивает её. */
	(function () {
		var head = document.getElementById('ctor-dock-head');
		var dock = document.getElementById('ctor-dock');
		if (!head || !dock) return;
		var y0 = null;
		var dy = 0;
		var dragged = false;
		head.addEventListener('pointerdown', function (e) {
			if (e.target.closest('button:not(.ctor-dock__grab)')) return;
			dragged = false;
			y0 = e.clientY;
			dy = 0;
			head.setPointerCapture(e.pointerId);
			dock.style.transition = 'none';
		});
		head.addEventListener('pointermove', function (e) {
			if (y0 === null) return;
			dy = e.clientY - y0;
			if (Math.abs(dy) > 6) dragged = true;
			dock.style.transform = 'translateY(' + Math.max(0, dy) + 'px)';
		});
		// Вверх — высокая шторка; вниз — из высокой в низкую, из низкой — свернуть.
		function end() {
			if (y0 === null) return;
			y0 = null;
			dock.style.transition = '';
			dock.style.transform = '';
			if (dy < -40) setHigh(true);
			else if (dy > 70) { if (sheetHigh) setHigh(false); else sheet(false); }
		}
		head.addEventListener('click', function (e) {
			if (!e.target.closest('.ctor-dock__grab') || dragged) return;
			setHigh(!sheetHigh);
		});
		head.addEventListener('pointerup', end);
		head.addEventListener('pointercancel', end);
	}());

	function setPanel(name) {
		if (name === 'design' && !isPhone()) name = 'upload';
		if (name !== S.panel) fontOpen = false;
		S.panel = name;
		if (DESIGN.indexOf(name) > 0) lastDesign = name;
		var railName = name === 'tpl' ? 'templates' : name;
		root.querySelectorAll('.ctor-rail [data-panel]').forEach(function (b) {
			if (b.dataset.panel === railName) b.setAttribute('aria-current', 'true');
			else b.removeAttribute('aria-current');
		});
		root.querySelectorAll('.ctor-panel__pane').forEach(function (p) { p.hidden = p.dataset.pane !== name; });
		renderPanel(name);
		syncMnav();
		if (root.classList.contains('is-ltfull') && name !== 'tpl') ltFull(false);
		// Телефон: шаблон приближается, пока открыты его настройки, и отдаляется после.
		if (isPhone() && sheetOpen()) { sizeDock(); stageAnim(); }
	}
	function renderPanel(name) {
		name = name || S.panel;
		var fn = PANELS[name];
		if (fn) fn(pane(name));
	}

	/* ═══════════ шаблоны ═══════════
	   Шаблон — слой type:'tpl' на стороне. Картинку слоя рисует движок
	   tpl-builder во встроенном режиме (window.PodvalTplApi): прозрачный PNG
	   по ширине печати шаблона. Шаблон на дизайне один — движок один. */
	var tplSrc = '';
	var tplBusy = false;
	var tplAgain = false;
	var tplGroup = '';
	function tplApi() { return window.PodvalTplApi || null; }
	function tplObj() {
		var f = null;
		Object.keys(S.objs).forEach(function (z) { S.objs[z].forEach(function (o) { if (o.type === 'tpl') f = o; }); });
		return f;
	}
	function objName(o) {
		if (o.type === 'text') return o.text;
		if (o.type === 'tpl') { var a = tplApi(); return a && a.templates[o.tplId] ? a.templates[o.tplId].title : ''; }
		return (upOf(o) || {}).name || '';
	}
	/* Цвет ткани для движка: светлая — white, тёмная — black. */
	function tplColor() {
		var c = C.colors.filter(function (x) { return x.value === S.color; })[0];
		return c && c.light ? 'white' : 'black';
	}
	function tplRender() {
		var api = tplApi();
		if (!api || !tplObj()) return;
		if (tplBusy) { tplAgain = true; return; }
		tplBusy = true;
		api.layer(1000, function (layer) {
			tplBusy = false;
			var o = tplObj();
			if (layer && layer.blob && o) {
				if (tplSrc) URL.revokeObjectURL(tplSrc);
				tplSrc = URL.createObjectURL(layer.blob);
				var zk = zoneOf(o.id);
				var h = o.w * layer.h / layer.w;
				if (o.fresh) {
					// Первый слой: ширина печати шаблона, но не больше рамки по обеим сторонам.
					var d = dims(zk);
					var k = Math.min(1, d.w / o.w, d.h / h);
					o.w *= k; h *= k;
					// По центру по ширине, у верха рамки — как грудной принт.
					o.x = (d.w - o.w) / 2;
					o.y = Math.max(0, Math.min(3, d.h - h));
					delete o.fresh;
				} else if (!o.rot) {
					h = tplKeepIn(o, zk, layer.h / layer.w);
				}
				o.h = h;
				o.snap = api.snapshot();
				hist.cur = snap();
				save();
				refresh(false);
			}
			if (tplAgain) { tplAgain = false; tplRender(); }
		});
	}
	/* Смена раскладки или вида низа меняет пропорцию слоя: ширина та же,
	   а высота растёт, и высокий вариант уходил за рамку. Слой ужимается и
	   сдвигается внутрь рамки; ширина, выбранная человеком (wantW), помнится,
	   и при более низком варианте слой к ней возвращается. Ручное изменение
	   размера (o.w не равна выставленной здесь autoW) сбрасывает память. */
	function tplKeepIn(o, zk, ratio) {
		var d = dims(zk);
		var want = (o.wantW && Math.abs(o.w - o.autoW) < 0.01) ? o.wantW : o.w;
		var k = Math.min(1, d.w / want, d.h / (want * ratio));
		var cx = o.x + o.w / 2;
		var w = want * k;
		if (k < 1) { o.wantW = want; o.autoW = w; } else { delete o.wantW; delete o.autoW; }
		var h = w * ratio;
		o.w = w;
		o.x = Math.max(0, Math.min(d.w - w, cx - w / 2));
		o.y = Math.max(0, Math.min(o.y, d.h - h));
		return h;
	}
	function tplPlace(id) {
		var api = tplApi();
		if (!api || !api.templates[id]) return;
		var old = tplObj();
		if (old && old.tplId === id) {
			S.sel = old.id;
			if (zoneOf(old.id) !== S.zone) S.zone = zoneOf(old.id);
		} else {
			if (old) { var z0 = zoneOf(old.id); S.objs[z0] = S.objs[z0].filter(function (x) { return x !== old; }); }
			/* Шаблонов для рукавов нет: с рукава шаблон встаёт на перед. */
			if (isSleeve(S.zone)) { S.zone = 'front'; S.zoom = 1; if (frameEdit) { frameEdit = false; root.classList.remove('is-frame-edit'); } }
			var w = parseFloat(api.templates[id].printWidthCm) || 30;
			var o = { id: uid('o'), type: 'tpl', tplId: id, x: 0, y: 0, w: w, h: w, rot: 0, fresh: true };
			S.objs[S.zone].push(o);
			S.sel = o.id;
			api.select(id);
			api.color(tplColor());
			commit();
		}
		setPanel('tpl');
		refresh(true);
		tplRender();
	}
	/* Фото шаблона в загрузке — плашка с прогрессом поверх слоя на холсте. */
	function tplBusy_() {
		var api = tplApi();
		var o = tplObj();
		var elx = o && objEls[o.id];
		if (!api || !elx) return;
		var pd = api.pending();
		var box = elx.querySelector('.ctor-obj__busy');
		if (!pd.n) { if (box) box.parentNode.removeChild(box); return; }
		if (!box) { box = document.createElement('div'); box.className = 'ctor-obj__busy'; elx.appendChild(box); }
		var pc = Math.round(pd.p * 100);
		box.innerHTML = '<b>' + esc(t('tpl.uploading', pd.n)) + ' ' + pc + '%</b><span class="pp-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + pc + '"><i style="--p:' + pd.p + '"></i></span>';
	}

	/* Сброс: исходные надписи и стили, без фото, на исходном месте в рамке. */
	function tplReset() {
		var api = tplApi();
		var o = tplObj();
		if (!api || !o) return;
		api.reset(o.tplId);
		api.color(tplColor());
		o.w = parseFloat(api.templates[o.tplId].printWidthCm) || 30;
		o.rot = 0;
		o.fresh = true;
		S.sel = o.id;
		commit();
		renderPanel('tpl');
		tplRender();
	}
	function tplBoot() {
		var api = tplApi();
		if (!api) return;
		api.on(function (kind) { if (kind === 'progress') tplBusy_(); else { tplBusy_(); tplRender(); } });
		var o = tplObj();
		if (o) {
			api.select(o.tplId, o.snap);
			api.color(tplColor());
			tplRender();
		}
		// Пришли с карточки шаблона — он сразу на футболке, настройки открыты.
		var go = startTpl;
		startTpl = null;
		if (!go || !api.templates[go.id]) return;
		var fresh = !(o && o.tplId === go.id);
		tplPlace(go.id);
		if (fresh && api.styles) api.styles(go.styles);
		if (isPhone()) sheet(true);
	}

	/* ═══════════ фон картинки ═══════════
	   Печатаем картинку как есть, вместе с фоном. «Убрать фон» убирает только
	   фон, связанный с краями картинки (заливка от краёв): тот же цвет внутри
	   рисунка остаётся. Превью — в браузере, окончательно фон убирает дизайнер. */
	var bgInfo = {};
	var bgCut = {};
	var BG_TOL = 48;
	/* Тост «У картинки сплошной фон» у выбранной картинки. Выключен (2026-12-12):
	   хватает переключателя в панели; вернуть — true, если клиенты не найдут его. */
	var BG_TOAST = false;
	function bgPixels(im, max) {
		var k = Math.min(1, max / Math.max(im.naturalWidth || 1, im.naturalHeight || 1));
		var w = Math.max(1, Math.round(im.naturalWidth * k));
		var h = Math.max(1, Math.round(im.naturalHeight * k));
		var c = document.createElement('canvas');
		c.width = w;
		c.height = h;
		var g = c.getContext('2d');
		g.drawImage(im, 0, 0, w, h);
		return { c: c, g: g, w: w, h: h, img: g.getImageData(0, 0, w, h) };
	}
	/* Фон по краям: доля прозрачных пикселей и медианный цвет непрозрачных. */
	function edgeStats(d, w, h) {
		var rs = [], gs = [], bs = [], clear = 0, all = 0;
		function take(x, y) {
			var p = (y * w + x) * 4;
			all++;
			if (d[p + 3] < 200) { clear++; return; }
			rs.push(d[p]); gs.push(d[p + 1]); bs.push(d[p + 2]);
		}
		for (var x = 0; x < w; x++) { take(x, 0); take(x, h - 1); }
		for (var y = 1; y < h - 1; y++) { take(0, y); take(w - 1, y); }
		function med(a) { a.sort(function (m, n) { return m - n; }); return a[a.length >> 1] || 0; }
		var rgb = [med(rs), med(gs), med(bs)];
		var near = 0;
		for (var i = 0; i < rs.length; i++) if (Math.abs(rs[i] - rgb[0]) + Math.abs(gs[i] - rgb[1]) + Math.abs(bs[i] - rgb[2]) <= BG_TOL) near++;
		return { alpha: clear / all > 0.3, solid: clear / all <= 0.3 && near / all >= 0.9, rgb: rgb };
	}
	function analyzeBg(u) {
		if (!u || bgInfo[u.id]) return;
		if (!u.src) { bgInfo[u.id] = { none: true }; return; }
		bgInfo[u.id] = { pending: true };
		loadImg(u.src).then(function (im) {
			try { var px = bgPixels(im, 200); bgInfo[u.id] = edgeStats(px.img.data, px.w, px.h); }
			catch (e) { bgInfo[u.id] = { none: true }; }
			renderToasts();
			if (S.panel === 'upload') renderPanel('upload');
		});
	}
	function cutBg(u) {
		if (!u || !u.src) return Promise.resolve();
		if (bgCut[u.id]) return bgCut[u.id].p;
		var job = { url: '' };
		job.p = loadImg(u.src).then(function (im) {
			if (!im) return;
			var px;
			try { px = bgPixels(im, 1600); } catch (e) { return; }
			var d = px.img.data, w = px.w, h = px.h, n = w * h;
			var bg = edgeStats(d, w, h).rgb;
			var seen = new Uint8Array(n);
			var stack = new Int32Array(n);
			var sp = 0;
			function dist(i) { var p = i * 4; return d[p + 3] < 16 ? 0 : Math.abs(d[p] - bg[0]) + Math.abs(d[p + 1] - bg[1]) + Math.abs(d[p + 2] - bg[2]); }
			function push(i) { if (!seen[i] && dist(i) <= BG_TOL) { seen[i] = 1; stack[sp++] = i; } }
			var x, y, i;
			for (x = 0; x < w; x++) { push(x); push((h - 1) * w + x); }
			for (y = 0; y < h; y++) { push(y * w); push(y * w + w - 1); }
			while (sp) {
				i = stack[--sp];
				d[i * 4 + 3] = 0;
				x = i % w;
				if (x > 0) push(i - 1);
				if (x < w - 1) push(i + 1);
				if (i >= w) push(i - w);
				if (i < n - w) push(i + w);
			}
			// Мягкий край: соседи убранного фона, близкие к нему по цвету, — полупрозрачные.
			for (i = 0; i < n; i++) {
				if (seen[i]) continue;
				x = i % w;
				if (!((x > 0 && seen[i - 1]) || (x < w - 1 && seen[i + 1]) || (i >= w && seen[i - w]) || (i < n - w && seen[i + w]))) continue;
				var dd = dist(i);
				if (dd < BG_TOL * 2) d[i * 4 + 3] = Math.round(d[i * 4 + 3] * (dd - BG_TOL) / BG_TOL);
			}
			px.g.putImageData(px.img, 0, 0);
			return new Promise(function (resolve) {
				px.c.toBlob(function (b) { if (b) job.url = URL.createObjectURL(b); resolve(); }, 'image/png');
			});
		}).then(function () { renderStage(); }, function () {});
		bgCut[u.id] = job;
		return job.p;
	}
	function srcOf(o) {
		var u = upOf(o);
		if (!u) return '';
		if (o.nobg && u.src) {
			var job = bgCut[u.id];
			if (!job) cutBg(u);
			else if (job.url) return job.url;
		}
		return u.src || '';
	}
	function waitCuts() {
		var jobs = [];
		Object.keys(S.objs).forEach(function (z) { S.objs[z].forEach(function (o) { if (o.type === 'image' && o.nobg && !o.hidden) jobs.push(cutBg(upOf(o))); }); });
		return Promise.all(jobs);
	}
	/* Блок «Фон картинки» для выбранной картинки — вверху панели загрузок. */
	function bgBlock() {
		var o = selObj();
		if (!o || o.type !== 'image') return '';
		var u = upOf(o);
		if (!u) return '';
		var bi = bgInfo[u.id];
		if (!bi) analyzeBg(u);
		bi = bgInfo[u.id] || {};
		var html = '<div class="ctor-bg"><div class="ctor-row"><span class="pp-field__label">' + esc(t('bg.title')) + '</span><span class="pp-small pp-muted ctor-bg__name">' + esc(u.name) + '</span></div>';
		if (bi.alpha && !o.nobg) return html + '<p class="pp-small">' + ic('check') + esc(t('bg.clear')) + '</p></div>';
		html += '<label class="pp-switch"><input type="checkbox" role="switch" id="ctor-nobg"' + (o.nobg ? ' checked' : '') + '>' + esc(t('bg.remove')) + '</label>';
		var note = o.nobg ? (u.src ? 'bg.on' : 'bg.on_file') : (bi.solid ? 'bg.solid' : 'bg.off');
		return html + '<p class="pp-small' + (!o.nobg && bi.solid ? '' : ' pp-muted') + '">' + esc(t(note)) + '</p></div>';
	}

	/* Список шрифтов остаётся открытым после выбора, чтобы перебирать шрифты подряд;
	   при перерисовке панели возвращаем прокрутку и фокус. */
	var fontOpen = false;
	var fontScroll = 0;
	var fontFocus = false;
	function fontList() { return $('ctor-font-list'); }
	function restoreFontList() {
		var l = fontList();
		if (!l) return;
		l.scrollTop = fontScroll;
		if (fontFocus) { var on = l.querySelector('.is-on') || l.querySelector('[role="option"]'); if (on) on.focus({ preventScroll: true }); }
	}
	function setFontOpen(open, focusList) {
		var l = fontList();
		var btn = $('ctor-font-btn');
		fontOpen = !!open && !!l;
		fontFocus = fontOpen && !!focusList;
		if (!l) return;
		l.hidden = !fontOpen;
		if (btn) btn.setAttribute('aria-expanded', String(fontOpen));
		if (fontOpen) {
			// Образец — текущий текст надписи (панель могла отрисоваться до набора).
			var o = selObj();
			var smp = o && o.type === 'text' ? (o.text.split('\n')[0] || '').trim().slice(0, 24) : '';
			if (smp) [].forEach.call(l.querySelectorAll('.ctor-fsel__smp'), function (x) { x.textContent = smp; });
			var on = l.querySelector('.is-on');
			if (on) l.scrollTop = on.offsetTop - l.clientHeight / 2 + on.offsetHeight / 2;
			fontScroll = l.scrollTop;
			if (focusList && on) on.focus({ preventScroll: true });
		}
	}

	/* Палитра цветов надписи: сетка кружков и свой цвет пипеткой.
	   auto=true — первым идёт «Контрастный» (пустое значение). */
	function palette(name, label, cur, auto) {
		var list = C.textColors || [];
		var known = '';
		list.forEach(function (c) { if (lower(c.hex) === lower(cur)) known = c.label; });
		var custom = !!cur && !known;
		var shown = auto && !cur ? t('text.auto') : (known || (custom ? t('text.custom') : ''));
		// Сетка — ровно 3 × 10; «Контрастный» и свой цвет — справа от подписи.
		var extra = '';
		if (auto) extra += '<label class="ctor-pal__c ctor-pal__c--auto" title="' + esc(t('text.auto')) + '"><input type="radio" name="' + name + '" value=""' + (!cur ? ' checked' : '') + ' aria-label="' + esc(t('text.auto')) + '"><span></span></label>';
		extra += '<label class="ctor-pal__c ctor-pal__c--custom' + (custom ? ' is-on' : '') + '" title="' + esc(t('text.custom')) + '"' + (custom ? ' style="--c:' + esc(cur) + '"' : '') + '><input type="color" id="' + name + '-c" value="' + esc(custom ? cur : '#ff5500') + '" aria-label="' + esc(t('text.custom')) + '"><span></span></label>';
		var html = '<div class="ctor-pal" role="radiogroup" aria-label="' + esc(label) + '"><div class="ctor-row ctor-pal__head"><span class="pp-field__label">' + esc(label) + (shown ? ': <span class="pp-muted">' + esc(shown) + '</span>' : '') + '</span><span class="ctor-pal__extra">' + extra + '</span></div><div class="ctor-pal__grid">';
		html += list.map(function (c) {
			return '<label class="ctor-pal__c" style="--c:' + esc(c.hex) + '" title="' + esc(c.label) + '"><input type="radio" name="' + name + '" value="' + esc(c.hex) + '"' + (lower(c.hex) === lower(cur) ? ' checked' : '') + ' aria-label="' + esc(c.label) + '"><span></span></label>';
		}).join('');
		return html + '</div></div>';
	}

	/* Телефон, «Текст»: шрифты лентой (образец и название), цвета — ряд частых и «Ещё». */
	var palMore = false;
	function fontRibbon(st, o) {
		var cur = fontOf(st);
		var smp = ((o ? o.text.split('\n')[0] : '').trim().slice(0, 8)) || 'Аа';
		return '<div class="ctor-field"><span class="pp-field__label" id="ctor-font-l">' + esc(t('text.font')) + ': <span class="pp-muted">' + esc(cur.label) + '</span></span>'
			+ '<div class="ctor-fribbon" role="listbox" aria-labelledby="ctor-font-l">' + FONTS.map(function (f) {
				var on = cur.family === f.family;
				return '<button type="button" class="ctor-fchip' + (on ? ' is-on' : '') + '" role="option" aria-selected="' + on + '" data-font="' + esc(f.family) + '"><span class="ctor-fchip__smp" style="font-family:\'' + esc(f.family) + '\';font-weight:' + f.weight + '">' + esc(smp) + '</span><span class="ctor-fchip__name">' + esc(f.label) + '</span></button>';
			}).join('') + '</div></div>';
	}
	function quickColors(cur) {
		var quick = C.textQuick || [];
		var known = quick.some(function (h) { return lower(h) === lower(cur); });
		if (palMore || (cur && !known)) {
			return palette('ctor-tcolor', t('text.color'), cur, false)
				+ (known || !cur ? '<button type="button" class="pp-btn pp-btn--text pp-btn--s ctor-pal__more" data-palmore>' + esc(t('text.colors_less')) + '</button>' : '');
		}
		var byHex = {};
		(C.textColors || []).forEach(function (c) { byHex[lower(c.hex)] = c.label; });
		var name = byHex[lower(cur)] || '';
		return '<div class="ctor-pal" role="radiogroup" aria-label="' + esc(t('text.color')) + '"><span class="pp-field__label">' + esc(t('text.color')) + (name ? ': <span class="pp-muted">' + esc(name) + '</span>' : '') + '</span><div class="ctor-pal__row">'
			+ quick.map(function (h) {
				return '<label class="ctor-pal__c" style="--c:' + esc(h) + '" title="' + esc(byHex[lower(h)] || h) + '"><input type="radio" name="ctor-tcolor" value="' + esc(h) + '"' + (lower(h) === lower(cur) ? ' checked' : '') + ' aria-label="' + esc(byHex[lower(h)] || h) + '"><span></span></label>';
			}).join('')
			+ '<button type="button" class="ctor-pal__morebtn" data-palmore>' + esc(t('text.colors_more')) + '</button></div></div>';
	}

	var PANELS = {
		upload: function (el) {
			var html = '<h2 class="pp-h pp-h--3">' + esc(t('upload.title')) + '</h2>';
			var longPx = Math.ceil(42 / 2.54 * (C.dpiGood || 150) / 100) * 100;
			html += '<button type="button" class="pp-slot pp-slot--empty ctor-up__drop" data-act="pick"><span class="pp-slot__inner">' + ic('upload') + '<b>' + esc(t('upload.drop')) + '</b>' + esc(t('upload.formats', Math.floor(LIMIT_MB))) + '<br>' + esc(t('upload.quality', longPx)) + '</span></button>';
			S.uploads.filter(function (u) { return u.status === 'loading'; }).forEach(function (u) {
				var p = Math.round((u.progress || 0) * 100);
				html += '<div class="ctor-up__item" aria-busy="true"><span class="pp-tex-concrete ctor-up__thumb"' + (u.src ? ' style="background-image:url(\'' + esc(u.src) + '\')"' : '') + '></span><div class="ctor-up__meta"><div class="ctor-row"><b>' + esc(u.name) + '</b><span class="pp-small pp-num">' + p + '%</span></div><span class="pp-progress" role="progressbar" aria-valuenow="' + p + '" aria-valuemin="0" aria-valuemax="100"><i style="--p:' + (p / 100) + '"></i></span><span class="pp-small">' + esc(t('upload.of', num(u.size * (u.progress || 0) / 1048576), num(u.size / 1048576) + ' МБ')) + '</span></div></div>';
			});
			if (S.error) {
				html += '<div class="ctor-up__err" role="alert">' + ic('warning') + '<div><b>' + esc(t('upload.failed', S.error.name)) + '</b><span>' + esc(S.error.msg) + '</span><button type="button" class="pp-btn pp-btn--text pp-btn--s" data-act="pick">' + esc(t('upload.other')) + '</button></div></div>';
			}
			html += bgBlock();
			var ready = S.uploads.filter(function (u) { return u.status === 'ready'; });
			if (ready.length) {
				html += '<div class="ctor-row"><span class="pp-field__label">' + esc(t('upload.mine')) + '</span><span class="pp-small">' + esc(t('upload.keep', C.uploadsDays)) + '</span></div><div class="ctor-up__grid">';
				ready.slice().reverse().forEach(function (u) {
					var used = 0;
					Object.keys(S.objs).forEach(function (z) { S.objs[z].forEach(function (o) { if (o.up === u.id) used++; }); });
					var long = Math.max(u.w || 0, u.h || 0);
					var low = long > 0 && long < 29.7 / 2.54 * C.dpiMin;
					var cls = 'ctor-up__tile' + (u.src ? ' has-img' : ' pp-tex-concrete') + (used ? ' is-used' : '') + (low ? ' is-low' : '');
					var label = u.name + (used ? ', ' + t('upload.on') : '') + ' — ' + t('upload.add');
					html += '<div class="' + cls + '"' + (u.src ? ' style="background-image:url(\'' + esc(u.src) + '\')"' : '') + ' role="button" tabindex="0" data-up="' + esc(u.id) + '" aria-label="' + esc(label) + '" title="' + esc(u.name) + '"><span class="ctor-up__name">' + esc(u.name) + '</span>' + (used ? '<span class="pp-badge pp-badge--count">' + used + '</span>' : '') + (low ? '<span class="pp-badge pp-badge--warning">' + long + ' px</span>' : '') + (used ? '' : '<button type="button" class="ctor-up__del" data-del="' + esc(u.id) + '" aria-label="' + esc(t('upload.remove')) + '">' + ic('close') + '</button>') + '</div>';
				});
				html += '</div>';
			}
			el.innerHTML = html;
		},

		text: function (el) {
			var o = selObj();
			var editing = o && o.type === 'text';
			var st = editing ? o : S.style;
			var texts = zoneObjs().filter(function (x) { return x.type === 'text'; });
			var phone = isPhone();
			var html = '<h2 class="pp-h pp-h--3">' + esc(t('text.title')) + '</h2>';
			var listHtml = '';

			// Слои-надписи этой стороны: выбрать или удалить, плюс новая.
			if (texts.length) {
				listHtml += '<div class="ctor-field"><span class="pp-field__label">' + esc(t('text.list')) + '</span><ul class="ctor-tx__list">' + texts.map(function (x) {
					var first = x.text.split('\n')[0] || ' ';
					return '<li class="ctor-tx__item' + (x.id === S.sel ? ' is-sel' : '') + (x.hidden ? ' is-hidden' : '') + '" data-layer="' + x.id + '"><span class="ctor-tx__dot" style="background:' + esc(x.color) + '"></span><b style="font-family:\'' + esc(fontOf(x).family) + '\'">' + esc(first) + '</b>'
						+ '<button type="button" class="pp-btn pp-btn--icon pp-btn--ghost pp-btn--s" data-tdel="' + x.id + '" aria-label="' + esc(t('text.remove', first)) + '">' + ic('trash') + '</button></li>';
				}).join('') + '</ul></div>';
			}
			var fieldHtml = '<div class="pp-field ctor-field"><label class="pp-field__label" for="ctor-text">' + esc(t(editing ? 'text.field' : 'text.field_new')) + '</label><textarea class="pp-textarea" id="ctor-text" rows="' + (phone ? 2 : 3) + '" maxlength="300" placeholder="' + esc(t('text.default')) + '">' + esc(editing ? o.text : '') + '</textarea></div>';
			var addHtml = '<button type="button" class="pp-btn pp-btn--secondary" data-act="add-text">' + ic('plus') + esc(t(editing ? 'text.add_more' : 'text.add')) + '</button>';
			if (phone) {
				// Телефон: в низкой шторке без прокрутки — поле, лента шрифтов, ряд цветов.
				// Список надписей, выравнивание, обводка и интервал — ниже.
				html += fieldHtml + fontRibbon(st, editing ? o : null) + quickColors(st.color) + listHtml + addHtml;
			} else {
				html += listHtml + fieldHtml + addHtml;
				if (!texts.length) html += '<p class="pp-small pp-muted">' + esc(t('text.hint')) + '</p>';
			}

			// Выравнивание: к краю рамки; строки многострочной надписи — так же.
			var al = [['left', 'align-left'], ['center', 'align-center'], ['right', 'align-right']];
			html += '<div class="ctor-field"><span class="pp-field__label">' + esc(t('text.align')) + '</span><div class="pp-zones ctor-tx__align" role="group" aria-label="' + esc(t('text.align')) + '" title="' + esc(t('text.align_hint')) + '">' + al.map(function (x) {
				var on = st.align === x[0];
				return '<button type="button" class="pp-zone" data-align="' + x[0] + '" aria-pressed="' + on + '" aria-selected="' + on + '" aria-label="' + esc(t('text.' + x[0])) + '" title="' + esc(t('text.' + x[0])) + '">' + ic(x[1]) + '</button>';
			}).join('') + '</div></div>';

			// Шрифт — выпадающий список по группам; образец — сама надпись в этом шрифте.
			var sample = (editing ? o.text.split('\n')[0] : '').trim().slice(0, 24) || t('text.default');
			var cur = fontOf(st);
			if (!phone) {
			html += '<div class="ctor-field ctor-fsel"><span class="pp-field__label" id="ctor-font-l">' + esc(t('text.font')) + '</span>'
				+ '<button type="button" class="ctor-fsel__btn" id="ctor-font-btn" aria-haspopup="listbox" aria-expanded="' + fontOpen + '" aria-controls="ctor-font-list" aria-labelledby="ctor-font-l ctor-font-btn">'
				+ '<span class="ctor-fsel__name" style="font-family:\'' + esc(cur.family) + '\';font-weight:' + cur.weight + '">' + esc(cur.label) + '</span><span class="pp-small pp-muted">' + esc(t('text.cats.' + (cur.cat || 'sans'))) + '</span>' + ic('chevron-down') + '</button>'
				+ '<div class="ctor-fsel__pop" id="ctor-font-list" role="listbox" aria-labelledby="ctor-font-l"' + (fontOpen ? '' : ' hidden') + '>';
			var cats = [];
			var byCat = {};
			FONTS.forEach(function (f) {
				var c = f.cat || 'sans';
				if (!byCat[c]) { byCat[c] = []; cats.push(c); }
				byCat[c].push(f);
			});
			cats.forEach(function (c) {
				html += '<div class="ctor-fsel__cat" role="presentation">' + esc(t('text.cats.' + c)) + '</div>';
				html += byCat[c].map(function (f) {
					var on = cur.family === f.family;
					return '<div class="ctor-fsel__opt' + (on ? ' is-on' : '') + '" role="option" tabindex="-1" aria-selected="' + on + '" data-font="' + esc(f.family) + '"><span class="ctor-fsel__smp" style="font-family:\'' + esc(f.family) + '\';font-weight:' + f.weight + '">' + esc(sample) + '</span><span class="pp-small pp-muted">' + esc(f.label) + '</span></div>';
				}).join('');
			});
			html += '</div></div>';

			html += palette('ctor-tcolor', t('text.color'), st.color, false);
			}

			// Обводка: включить и выбрать цвет (по умолчанию — контрастный к буквам).
			html += '<div class="ctor-field"><label class="pp-switch"><input type="checkbox" role="switch" id="ctor-stroke"' + (st.stroke ? ' checked' : '') + '>' + esc(t('text.stroke')) + '</label>';
			if (st.stroke) html += palette('ctor-scolor', t('text.stroke_color'), st.sc || '', true);
			html += '</div>';

			var ls = st.ls || 0;
			html += '<div class="ctor-field"><div class="ctor-row"><label class="pp-field__label" for="ctor-ls">' + esc(t('text.spacing')) + '</label><output class="pp-small pp-muted" id="ctor-ls-v">' + lsLabel(ls) + '</output></div><input type="range" class="ctor-range" id="ctor-ls" min="-0.1" max="0.6" step="0.01" value="' + ls + '"></div>';
			var rib = el.querySelector('.ctor-fribbon');
			var ribX = rib ? rib.scrollLeft : null;
			el.innerHTML = html;
			if (fontOpen) restoreFontList();
			rib = el.querySelector('.ctor-fribbon');
			if (rib) {
				var on = rib.querySelector('.is-on');
				if (ribX !== null) rib.scrollLeft = ribX;
				else if (on) rib.scrollLeft = Math.max(0, on.offsetLeft - 16);
			}
		},

		/* Телефон: разводящая шторка «Дизайн» (ConstructorMobileStates, «Шторка „Дизайн“»). */
		design: function (el) {
			// Шаблон уже на изделии — плитка ведёт сразу в его настройки и называет его.
			var to = tplObj();
			var tiles = [['upload', 'upload', t('m_hub.upload')], ['text', 'text', t('m_hub.text', FONTS.length)], ['templates', 'template', to ? objName(to) : t('m_hub.templates'), to ? 'tpl' : 'templates'], ['layers', 'layers', t('m_hub.layers')]];
			// «Слои» нужны, когда есть что упорядочить.
			if (zoneObjs().length < 2) tiles.pop();
			if (isSleeve(S.zone)) tiles.splice(2, 1);
			var html = '<h2 class="pp-h pp-h--3">' + esc(t('m_design')) + '</h2><div class="ctor-hub">' + tiles.map(function (x) {
				return '<button type="button" class="pp-option ctor-hub__tile" data-hub="' + (x[3] || x[0]) + '"><span class="pp-option__icon">' + ic(x[1]) + '</span><span class="pp-option__title">' + esc(t('rail.' + x[0])) + '</span><span class="pp-option__desc">' + esc(x[2]) + '</span></button>';
			}).join('') + '</div>';
			var ready = S.uploads.filter(function (u) { return u.status === 'ready' && u.src; }).slice(-5).reverse();
			if (ready.length) {
				html += '<span class="pp-small">' + esc(t('m_hub.recent')) + '</span><div class="ctor-hub__recent">' + ready.map(function (u) {
					return '<button type="button" class="ctor-hub__up" data-up="' + esc(u.id) + '" style="background-image:url(\'' + esc(u.src) + '\')" aria-label="' + esc(u.name + ' — ' + t('upload.add')) + '"></button>';
				}).join('') + '</div>';
			}
			el.innerHTML = html;
		},

		product: function (el) {
			var html = '<h2 class="pp-h pp-h--3">' + esc(t('product.title')) + '</h2>';
			if (C.models.length > 1) {
				html += '<div class="ctor-pr__cuts" role="radiogroup" aria-label="' + esc(t('product.cut')) + '">' + C.models.map(function (m) {
					var desc = [m.desc, m.from ? t('product.from', '') : ''].filter(Boolean).join(' · ');
					return '<label class="pp-option"><input type="radio" name="ctor-model" value="' + esc(m.value) + '"' + (m.value === S.model ? ' checked' : '') + '><span class="pp-option__title">' + esc(m.label) + '</span><span class="pp-option__desc">' + esc(desc) + (m.from ? money(m.from) : '') + '</span></label>';
				}).join('') + '</div>';
			}
			// Телефон: цвет — в «Изделии», чтобы не занимать место под макетом.
			if (C.colors.length > 1) html += '<fieldset class="ctor-field ctor-m ctor-pr__colors"><legend class="pp-field__label">' + esc(t('colors')) + '</legend><div class="pp-swatches">' + colorsHtml('ctor-color-m') + '</div></fieldset>';
			var chart = document.getElementById('ctor-size-chart');
			html += '<div class="ctor-field"><div class="ctor-row"><span class="pp-field__label">' + esc(t('product.sizes')) + '</span>' + (chart ? '<button type="button" class="pp-link pp-small ctor-link" data-act="chart">' + esc(t('product.chart')) + '</button>' : '') + '</div><div class="pp-sizes ctor-pr__sizes">';
			C.sizes.forEach(function (s) {
				var n = S.qty[s] || 0;
				if (!sizeAvailable(s)) {
					html += '<div class="pp-size is-disabled"><span class="pp-size__name">' + esc(s) + '</span><span class="pp-size__note">' + esc(t('product.na')) + '</span></div>';
					return;
				}
				html += '<div class="pp-size' + (n ? ' is-filled' : '') + '"><span class="pp-size__name">' + esc(s) + '</span><div class="pp-stepper"><button type="button" data-qty="' + esc(s) + '" data-d="-1" aria-label="' + esc(t('product.sub', s)) + '"' + (n ? '' : ' disabled') + '>' + ic('minus') + '</button><output>' + n + '</output><button type="button" data-qty="' + esc(s) + '" data-d="1" aria-label="' + esc(t('product.add', s)) + '">' + ic('plus') + '</button></div></div>';
			});
			html += '</div></div>';
			var n = totalQty();
			var from = C.bulkFrom || 0;
			if (from) {
				var msg = n > 0 && n < from ? t('product.bulk_n', from - n) : t('product.bulk', from);
				html += '<div class="ctor-pr__bulk"><span class="pp-badge pp-badge--new">' + from + '+</span><span class="pp-small">' + esc(msg) + '</span></div>';
			}
			// Телефон: пожелания живут здесь, а не в нижней строке.
			if (isPhone()) {
				html += '<div class="pp-field ctor-field"><label class="pp-field__label" for="ctor-note-m">' + ic('note') + ' ' + esc(t('note.title')) + '</label><textarea class="pp-textarea ctor-note-m" id="ctor-note-m" rows="2" maxlength="1000" placeholder="' + esc(t('note.placeholder')) + '">' + esc(S.note || '') + '</textarea><span class="pp-small pp-muted">' + esc(t('note.hint')) + '</span></div>';
			}
			// Телефон: шторка закрывается кнопкой с итогом по количеству.
			html += '<button type="button" class="pp-btn pp-btn--primary pp-btn--block ctor-m ctor-done" data-sheet-close>' + esc(t('m_done', n)) + '</button>';
			el.innerHTML = html;
			currencyRefresh();
		},

		layers: function (el) {
			var z = ZMAP[S.zone];
			var list = zoneObjs().slice().reverse();
			var html = '<h2 class="pp-h pp-h--3">' + esc(t('layers.title', lower(z.label))) + '</h2>';
			// Телефон: рамка закреплена — настроить её можно отсюда или из «Ещё» у объекта.
			if (isPhone() && movable(S.zone)) html += '<button type="button" class="pp-btn pp-btn--secondary pp-btn--s" data-act="frame">' + ic('frame') + esc(t('obj.frame')) + '</button>';
			if (!list.length) {
				html += '<p class="pp-small pp-muted">' + esc(t('layers.empty')) + '</p>';
			} else {
				html += '<ul class="ctor-ly">' + list.map(function (o) {
					var u = upOf(o);
					var thumb = o.type === 'text'
						? '<span class="ctor-ly__thumb" style="font-family:\'' + esc(fontOf(o).family) + '\'">Аа</span>'
						: '<span class="ctor-ly__thumb' + (u && u.src ? '' : ' pp-tex-concrete') + '"' + (u && u.src ? ' style="background-image:url(\'' + esc(u.src) + '\')"' : '') + '></span>';
					var name = o.type === 'text' ? o.text.split('\n')[0] : objName(o);
					var bb = bbox(o);
					var meta = (o.type === 'text' ? t('layers.text', fontOf(o).label) + ' · ' + objFormat(o) : objFormat(o) + ' · ' + num(bb.w) + ' × ' + num(bb.h) + ' см') + (o.nobg ? ' · ' + t('bg.layer') : '');
					var out = !o.hidden && needsApproval(o) ? ' · <span class="ctor-ly__out">' + esc(t('layers.out')) + '</span>' : '';
					return '<li class="ctor-ly__row' + (o.id === S.sel ? ' is-sel' : '') + (o.hidden ? ' is-hidden' : '') + '" data-layer="' + o.id + '">' + thumb + '<div class="ctor-ly__body"><b>' + esc(name) + '</b><span class="pp-small">' + esc(meta) + out + '</span></div>'
						+ '<button type="button" class="pp-btn pp-btn--icon pp-btn--ghost pp-btn--s" data-hide="' + o.id + '" aria-pressed="' + !!o.hidden + '" aria-label="' + esc(t(o.hidden ? 'layers.show' : 'layers.hide')) + '">' + ic(o.hidden ? 'eye-off' : 'eye') + '</button>'
						+ '<button type="button" class="pp-btn pp-btn--icon pp-btn--ghost pp-btn--s" data-lock="' + o.id + '" aria-pressed="' + !!o.locked + '" aria-label="' + esc(t(o.locked ? 'layers.unlock' : 'layers.lock')) + '">' + ic('lock') + '</button></li>';
				}).join('') + '</ul><p class="pp-small pp-muted">' + esc(t('layers.hint')) + '</p>';
			}
			el.innerHTML = html;
		},

		templates: function (el) {
			var api = tplApi();
			var html = '<h2 class="pp-h pp-h--3">' + esc(t('templates.title')) + '</h2>';
			if (!api) {
				html += '<p class="pp-small pp-muted">' + esc(t('templates.hint')) + '</p><div class="ctor-tp">' + (C.templates || []).map(function (tp) {
					return '<a class="ctor-tp__card" href="' + esc(tp.url) + '"><span class="ctor-tp__img"' + (tp.img ? ' style="background-image:url(\'' + esc(tp.img) + '\')"' : '') + '></span><b>' + esc(tp.title) + '</b></a>';
				}).join('') + '</div>';
				el.innerHTML = html;
				return;
			}
			var groups = api.groups || {};
			var gkeys = Object.keys(groups);
			var cur = tplObj();
			html += '<p class="pp-small pp-muted">' + esc(t('tpl.hint')) + '</p>';
			if (gkeys.length > 1) {
				html += '<div class="pp-chips ctor-tp__filter" role="group" aria-label="' + esc(t('templates.title')) + '">'
					+ ['', ].concat(gkeys).map(function (g) {
						return '<button type="button" class="pp-chip" data-tpl-group="' + esc(g) + '" aria-pressed="' + (tplGroup === g) + '">' + esc(g ? groups[g] : t('tpl.all')) + '</button>';
					}).join('') + '</div>';
			}
			html += '<div class="ctor-tp">' + Object.keys(api.templates).filter(function (id) {
				return !tplGroup || api.templates[id].group === tplGroup;
			}).map(function (id) {
				var tp = api.templates[id];
				var ph = tp.photos || {};
				var n = ph.max ? (ph.min === ph.max ? t('tpl.photos', ph.min) : t('tpl.photos', ph.min + '–' + ph.max)) : t('tpl.photos_none');
				return '<button type="button" class="ctor-tp__card' + (cur && cur.tplId === id ? ' is-active' : '') + '" data-tpl-pick="' + esc(id) + '"><span class="ctor-tp__img"' + (tp.preview ? ' style="background-image:url(\'' + esc(tp.preview) + '\')"' : '') + '></span><b>' + esc(tp.title) + '</b><span class="pp-small ctor-tp__meta">' + esc(n) + '</span></button>';
			}).join('') + '</div>';
			el.innerHTML = html;
		},

		/* Настройки шаблона: шаги движка tpl-builder живут в разметке панели
		   (#tplb-steps), здесь — только шапка. */
		tpl: function (el) {
			if (!el) return;
			var head = el.querySelector('#ctor-tpl-head');
			var steps = el.querySelector('#tplb-steps');
			var o = tplObj();
			var api = tplApi();
			if (steps) steps.hidden = !o;
			if (!head) return;
			var tp = o && api ? api.templates[o.tplId] : null;
			// Шаблон убрали с футболки (корзина на холсте, «Слои») — назад к списку основ.
			if (!tp) { setPanel('templates'); return; }
			head.innerHTML = '<button type="button" class="pp-btn pp-btn--text pp-btn--s ctor-tplpane__back" data-hub="templates">' + ic('chevron-left') + esc(t('tpl.back')) + '</button>'
				+ '<div class="ctor-row"><h2 class="pp-h pp-h--3">' + esc(tp.title) + '</h2><button type="button" class="pp-btn pp-btn--text pp-btn--s ctor-tplpane__reset" data-tpl-reset title="' + esc(t('tpl.reset_t')) + '">' + ic('refresh') + '<span>' + esc(t('tpl.reset')) + '</span></button></div>'
				+ (zoneOf(o.id) !== S.zone ? '<p class="pp-small pp-muted">' + esc(t('tpl.other_side', (ZMAP[zoneOf(o.id)] || {}).label || '')) + '</p>' : '');
		},

		help: function (el) {
			var items = get('help.items') || [];
			var html = '<h2 class="pp-h pp-h--3">' + esc(t('help.title')) + '</h2><ol class="ctor-help">' + items.map(function (s) { return '<li>' + esc(s) + '</li>'; }).join('') + '</ol>';
			var c = C.contact || {};
			if (c.telegram || c.phone) {
				html += '<p class="pp-small">' + esc(t('help.ask')) + '</p><div class="ctor-row" style="justify-content:flex-start">';
				if (c.telegram) html += '<a class="pp-btn pp-btn--secondary pp-btn--s" href="' + esc(c.telegram) + '" target="_blank" rel="noopener">Telegram' + ic('external') + '</a>';
				if (c.phone) html += '<a class="pp-btn pp-btn--text pp-btn--s" href="tel:' + esc(c.phone.replace(/[^\d+]/g, '')) + '">' + ic('phone') + esc(c.phone) + '</a>';
				html += '</div>';
			}
			el.innerHTML = html;
		}
	};

	/* Полное обновление после изменения. panels=true — перерисовать и панель. */
	var lastPanelSel = null;
	var keepText = false;
	function refresh(panels) {
		// Шаблонов для рукавов нет — на рукаве раздел «Шаблоны» в меню не показываем.
		var railTpl = root.querySelector('.ctor-rail [data-panel="templates"]');
		if (railTpl) railTpl.hidden = isSleeve(S.zone);
		renderZones();
		renderStage();
		renderSummary();
		if (panels || S.panel === 'layers' || S.panel === 'upload') {
			if (S.panel === 'text') {
				var active = document.activeElement;
				if (!(active && active.id === 'ctor-text') || (lastPanelSel !== S.sel && !keepText)) renderPanel('text');
			} else {
				renderPanel();
			}
		}
		lastPanelSel = S.sel;
	}

	/* ═══════════ загрузка файлов ═══════════ */

	function extOf(name) { var m = /\.([a-z0-9]+)$/i.exec(name || ''); return m ? m[1].toLowerCase() : ''; }
	var DRAWABLE = ['png', 'jpg', 'jpeg', 'webp', 'svg', 'gif', 'bmp'];

	function pickFiles() { $('ctor-file').click(); }

	function handleFiles(files, zkey) {
		[].slice.call(files || []).forEach(function (f) { uploadFile(f, zkey || S.zone); });
	}

	function fail(name, msg) {
		S.error = { name: name, msg: msg };
		toast('danger', t('toast.fail_t'), msg, t('upload.other'), 'pick');
		if (S.panel !== 'upload') setPanel('upload'); else renderPanel('upload');
	}

	function uploadFile(file, zkey) {
		var ext = extOf(file.name);
		if ((C.exts || []).indexOf(ext) < 0) { fail(file.name, t('upload.bad_type', ext || '?')); return; }
		if (file.size > LIMIT_MB * 1048576) { fail(file.name, t('upload.too_big', num(file.size / 1048576), Math.floor(LIMIT_MB))); return; }
		S.error = null;
		var u = { id: uid('u'), name: file.name, ext: ext, size: file.size, status: 'loading', progress: 0, zone: zkey, w: 0, h: 0, src: '' };
		S.uploads.push(u);
		/* Размеры меряет браузер: он учитывает EXIF-поворот фото с телефона, сервер — нет.
		   Пока картинка не измерена, ставить её на макет рано — пропорции будут неверными. */
		var probing = false, afterProbe = null;
		if (DRAWABLE.indexOf(ext) > -1) {
			u.local = URL.createObjectURL(file);
			u.src = u.local;
			probing = true;
			var probe = new Image();
			probe.onload = probe.onerror = function () {
				if (probe.naturalWidth) {
					if (ext !== 'svg') { u.w = probe.naturalWidth; u.h = probe.naturalHeight; }
					u.ar = probe.naturalHeight / probe.naturalWidth;
				}
				probing = false;
				if (afterProbe) { var f = afterProbe; afterProbe = null; f(); }
			};
			probe.src = u.local;
		}
		if (S.panel !== 'upload') setPanel('upload');
		refresh(true);

		var fd = new FormData();
		fd.append('action', 'podval_upload_print');
		fd.append('_wpnonce', C.nonce);
		fd.append('podval_print_file', file);
		var xhr = new XMLHttpRequest();
		xhr.open('POST', C.ajaxUrl);
		var tick = 0;
		xhr.upload.onprogress = function (e) {
			if (!e.lengthComputable) return;
			u.progress = e.loaded / e.total * 0.97;
			var now = Date.now();
			if (now - tick > 120) { tick = now; renderBusy(); if (S.panel === 'upload') renderPanel('upload'); }
		};
		xhr.onerror = function () { done(null, t('upload.net')); };
		xhr.onload = function () {
			var res = null;
			try { res = JSON.parse(xhr.responseText); } catch (e) { res = null; }
			if (!res || !res.success) { done(null, (res && res.data && res.data.message) || t('upload.net')); return; }
			done(res.data, '');
		};
		xhr.send(fd);

		function done(data, err) {
			if (err) {
				S.uploads.splice(S.uploads.indexOf(u), 1);
				if (u.local) URL.revokeObjectURL(u.local);
				fail(file.name, err);
				refresh(true);
				return;
			}
			u.fileId = data.id;
			u.url = data.url;
			u.remote = data.can_preview ? data.url : (data.preview || '');
			if (!u.src) u.src = u.remote;
			u.status = 'ready';
			u.progress = 1;
			var finish = function () {
				if (!u.w && data.width && data.height) { u.w = data.width; u.h = data.height; }
				if (!u.w && u.src) {
					var im = new Image();
					im.onload = function () { u.ar = im.naturalHeight / (im.naturalWidth || 1); place(); };
					im.onerror = place;
					im.src = u.src;
				} else {
					place();
				}
			};
			var place = function () {
				if (S.zone !== zkey) S.zone = zkey;
				addImage(u, zkey);
				save();
			};
			if (probing) afterProbe = finish; else finish();
		}
	}

	/* ═══════════ действия с объектом ═══════════ */

	function act(name) {
		var o = selObj();
		if (name === 'frame') { objMore(false); setFrameEdit(true); return; }
		if (name === 'more') { objMore(); return; }
		objMore(false);
		if (!o) return;
		if (name === 'edit') {
			tapEdit(o);
			if (o.type === 'text') { var tx = $('ctor-text'); if (tx) tx.focus(); }
			return;
		}
		var z = dims(S.zone);
		var list = zoneObjs();
		var i = list.indexOf(o);
		switch (name) {
			case 'rotate':
				o.rot = ((Math.round((o.rot || 0) / 90) * 90 + 90) % 360);
				if (o.rot > 180) o.rot -= 360;
				break;
			case 'fit':
				var b = bbox(o);
				var k = Math.min(z.w / b.w, z.h / b.h);
				resizeBy(o, k);
				var b2 = bbox(o);
				o.x += (z.w - b2.w) / 2 - b2.x;
				o.y += (z.h - b2.h) / 2 - b2.y;
				break;
			case 'center':
				o.x = (z.w - o.w) / 2;
				break;
			case 'duplicate':
				if (o.type === 'tpl') return; // шаблон на дизайне один
				var c = JSON.parse(JSON.stringify(o));
				c.id = uid('o');
				c.x += 1; c.y += 1; c.locked = false;
				list.splice(i + 1, 0, c);
				S.sel = c.id;
				break;
			case 'up':
				if (i < list.length - 1) { list.splice(i, 1); list.splice(i + 1, 0, o); }
				break;
			case 'down':
				if (i > 0) { list.splice(i, 1); list.splice(i - 1, 0, o); }
				break;
			case 'nobg':
				if (o.type !== 'image') return;
				o.nobg = !o.nobg;
				o.bgSet = true;
				break;
			case 'delete':
				list.splice(i, 1);
				S.sel = null;
				break;
			case 'fitfmt':
				var mf = maxFormat();
				var bb = bbox(o);
				var land = bb.w > bb.h;
				var kk = Math.min((land ? mf.h : mf.w) / bb.w, (land ? mf.w : mf.h) / bb.h);
				if (kk < 1) resizeBy(o, kk * 0.99, true);
				break;
			case 'shrink':
				var fix = lowFix(o);
				if (fix && fix.k) resizeBy(o, fix.k, true);
				break;
		}
		commit();
		refresh(true);
	}
	function resizeBy(o, k, keepCenter) {
		delete o.auto;
		var cx = o.x + o.w / 2;
		var cy = o.y + o.h / 2;
		if (o.type === 'text') { o.fs = Math.max(0.5, o.fs * k); fitText(o); }
		else { o.w = Math.max(0.5, o.w * k); o.h = Math.max(0.5, o.h * k); }
		if (keepCenter !== false) { o.x = cx - o.w / 2; o.y = cy - o.h / 2; }
	}

	/* ═══════════ мышь и палец ═══════════ */

	var drag = null;

	function pointFromEvent(e) {
		var r = view.getBoundingClientRect();
		return { x: e.clientX - r.left, y: e.clientY - r.top };
	}
	/* Указатель в см от угла рамки (с учётом её поворота). */
	function localFromEvent(e) { var p = pointFromEvent(e); return toLocal(S.zone, p.x / G.size, p.y / G.size); }
	function capture(e) { e.preventDefault(); view.setPointerCapture(e.pointerId); }
	function zoneStart(mode, e) {
		var p = pointFromEvent(e);
		var f = frameGeo(S.zone);
		var cx = f.cx * G.size;
		var cy = f.cy * G.size;
		drag = { mode: mode, px: p.x, py: p.y, s0: JSON.parse(JSON.stringify(zt(S.zone))), cx: cx, cy: cy, a0: Math.atan2(p.y - cy, p.x - cx), start: snap() };
		capture(e);
	}
	/* Направляющая середины изделия, пока тянут рамку. */
	var zoneGuideEl = null;
	function zoneGuide(show) {
		if (!zoneGuideEl) { zoneGuideEl = document.createElement('span'); zoneGuideEl.className = 'ctor-guide'; view.appendChild(zoneGuideEl); }
		zoneGuideEl.hidden = !show;
		if (!show) return;
		var g = geo(S.zone);
		var b = g.body || g.rect;
		zoneGuideEl.style.cssText = 'left:' + (g.rect.x + g.rect.w / 2) * G.size + 'px;top:' + b.y * G.size + 'px;height:' + b.h * G.size + 'px';
	}
	function zoneLive() {
		layout();
		placeSel();
		renderHint();
		renderStatus();
		renderToasts();
	}

	/* Два пальца на выбранном объекте: масштаб и поворот (pinch). */
	var touches = {};
	function pinchGeo() {
		var ids = Object.keys(touches);
		var a = touches[ids[0]];
		var b = touches[ids[1]];
		return { d: Math.hypot(b.x - a.x, b.y - a.y) || 1, a: Math.atan2(b.y - a.y, b.x - a.x) };
	}
	function forget(e) { delete touches[e.pointerId]; }
	view.addEventListener('pointerup', forget);
	view.addEventListener('pointercancel', forget);

	view.addEventListener('pointerdown', function (e) {
		if (e.pointerType === 'touch') touches[e.pointerId] = pointFromEvent(e);
		if (e.pointerType === 'touch' && Object.keys(touches).length === 2) {
			var po = selObj();
			if (po && !po.locked && zoneOf(po.id) === S.zone) {
				var pg = pinchGeo();
				var prev = drag && drag.o === po ? drag.start : JSON.stringify(po);
				drag = { mode: 'pinch', o: po, d0: pg.d, a0: pg.a, st: JSON.parse(JSON.stringify(po)), start: prev };
				view.setPointerCapture(e.pointerId);
				e.preventDefault();
			} else if (isPhone() && !sheetOpen()) {
				// Щипок по пустому месту — масштаб вида (вместо кнопок «+/−»).
				var vg = pinchGeo();
				drag = { mode: 'vzoom', d0: vg.d, z0: S.zoom || 1 };
				view.setPointerCapture(e.pointerId);
				e.preventDefault();
			}
			return;
		}
		if (e.button !== 0) return;
		var tg = e.target;
		if (tg.closest('[data-zone-reset],[data-zone-land],[data-hint-ok],[data-zone-done]')) return;
		if (tg.closest('[data-zone-rot]')) { zoneStart('zrot', e); return; }
		if (tg.closest('[data-zone-drag]')) { zoneStart('zone', e); return; }
		var h = tg.closest('[data-h]');
		var o = selObj();
		var q = localFromEvent(e);
		if (h && o && !o.locked) {
			var cx = o.x + o.w / 2;
			var cy = o.y + o.h / 2;
			drag = { mode: h.dataset.h === 'rot' ? 'rot' : 'size', o: o, cx: cx, cy: cy, d0: Math.hypot(q.x - cx, q.y - cy) || 1, a0: Math.atan2(q.y - cy, q.x - cx), rot0: o.rot || 0, start: JSON.stringify(o) };
			capture(e);
			return;
		}
		var el = tg.closest('.ctor-obj');
		if (el) {
			var obj = findObj(el.dataset.id);
			if (!obj) return;
			e.preventDefault();
			var changed = S.sel !== obj.id;
			var was = !changed;
			S.sel = obj.id;
			// Настройки выбранного — в своей панели: картинка → «Загрузить», надпись → «Текст».
			if (changed && obj.type === 'image' && S.panel === 'text') setPanel('upload');
			else if (changed && obj.type === 'text' && S.panel === 'upload') setPanel('text');
			else if (changed && obj.type === 'tpl' && (S.panel === 'upload' || S.panel === 'text')) setPanel('tpl');
			if (changed) refresh(true);
			if (obj.locked) { if (was) tapEdit(obj); return; }
			drag = { mode: 'move', o: obj, qx: q.x, qy: q.y, x0: obj.x, y0: obj.y, start: JSON.stringify(obj), was: was };
			capture(e);
			return;
		}
		if (tg.closest('#ctor-drop')) return;
		// Пустое место в рамке: щелчок снимает выделение, протяжка двигает рамку.
		if (S.frame && frameMovable(S.zone) && tg.closest('#ctor-zone')) { zoneStart('zone-maybe', e); return; }
		if (S.sel) { S.sel = null; refresh(true); }
	});

	view.addEventListener('pointermove', function (e) {
		if (touches[e.pointerId]) touches[e.pointerId] = pointFromEvent(e);
		if (!drag) return;
		if (drag.mode === 'vzoom') {
			if (Object.keys(touches).length < 2) return;
			S.zoom = clamp(drag.z0 * pinchGeo().d / drag.d0, 1, 3);
			renderStage();
			return;
		}
		if (drag.mode === 'pinch') {
			if (Object.keys(touches).length < 2) return;
			var pg = pinchGeo();
			var po = drag.o;
			var st0 = drag.st;
			var pk = pg.d / drag.d0;
			if (po.type !== 'text' && Math.min(st0.w, st0.h) * pk < 0.5) pk = 0.5 / Math.min(st0.w, st0.h);
			po.w = st0.w; po.h = st0.h; po.x = st0.x; po.y = st0.y; if (st0.fs) po.fs = st0.fs;
			resizeBy(po, pk);
			var pr = (st0.rot || 0) + (pg.a - drag.a0) * 180 / Math.PI;
			pr = ((pr + 540) % 360) - 180;
			var pn = Math.round(pr / 45) * 45;
			if (Math.abs(pr - pn) < 5) pr = pn;
			po.rot = Math.round(pr);
			placeObj(po);
			placeSel();
			renderStatus();
			return;
		}
		var p = pointFromEvent(e);
		if (drag.mode === 'zone-maybe') {
			if (Math.hypot(p.x - drag.px, p.y - drag.py) < 4) return;
			drag.mode = 'zone';
		}
		if (drag.mode === 'zone') {
			var pc = unit(S.zone) * G.size;
			var s = zt(S.zone);
			s.x = drag.s0.x + (p.x - drag.px) / pc;
			s.y = drag.s0.y + (p.y - drag.py) / pc;
			// Липнет к середине изделия и к месту по умолчанию по высоте.
			var sx = Math.abs(s.x) < 8 / pc;
			if (sx) s.x = 0;
			if (Math.abs(s.y) < 8 / pc) s.y = 0;
			S.zt[S.zone] = s;
			clampZone(S.zone);
			zoneGuide(sx && Math.abs(zt(S.zone).x) < 0.01);
			zoneLive();
			return;
		}
		if (drag.mode === 'zrot') {
			var za = Math.atan2(p.y - drag.cy, p.x - drag.cx);
			var zr = drag.s0.rot + (za - drag.a0) * 180 / Math.PI;
			zr = ((zr + 540) % 360) - 180;
			var zn = Math.round(zr / 45) * 45;
			if (Math.abs(zr - zn) < 5) zr = zn;
			var s2 = zt(S.zone);
			s2.rot = clamp(Math.round(zr), -90, 90);
			S.zt[S.zone] = s2;
			clampZone(S.zone);
			zoneLive();
			return;
		}
		var q = localFromEvent(e);
		var o = drag.o;
		var d = dims(S.zone);
		var gv = $('ctor-guide-v');
		var gh = $('ctor-guide-h');
		if (drag.mode === 'move') {
			o.x = drag.x0 + q.x - drag.qx;
			o.y = drag.y0 + q.y - drag.qy;
			var sn = 6 / G.ppc;
			var cx = o.x + o.w / 2;
			var cy = o.y + o.h / 2;
			var sv = Math.abs(cx - d.w / 2) < sn;
			var sh = Math.abs(cy - d.h / 2) < sn;
			if (sv) o.x = d.w / 2 - o.w / 2;
			if (sh) o.y = d.h / 2 - o.h / 2;
			gv.hidden = !sv;
			gh.hidden = !sh;
			if (sv) gv.style.cssText = 'left:' + d.w / 2 * G.ppc + 'px;top:-18px;height:' + (G.zh + 36) + 'px';
			if (sh) gh.style.cssText = 'top:' + d.h / 2 * G.ppc + 'px;left:-18px;width:' + (G.zw + 36) + 'px';
		} else if (drag.mode === 'size') {
			var k = Math.hypot(q.x - drag.cx, q.y - drag.cy) / drag.d0;
			var st = JSON.parse(drag.start);
			o.w = st.w; o.h = st.h; o.x = st.x; o.y = st.y; if (st.fs) o.fs = st.fs;
			if (o.type !== 'text' && Math.min(st.w, st.h) * k < 0.5) k = 0.5 / Math.min(st.w, st.h);
			resizeBy(o, k);
		} else {
			var a = Math.atan2(q.y - drag.cy, q.x - drag.cx);
			var rot = drag.rot0 + (a - drag.a0) * 180 / Math.PI;
			rot = ((rot + 540) % 360) - 180;
			var near = Math.round(rot / 45) * 45;
			if (Math.abs(rot - near) < 4) rot = near;
			o.rot = Math.round(rot);
		}
		placeObj(o);
		placeSel();
		renderStatus();
		$('ctor-zone').classList.toggle('is-out', isOut(o) || issues().out);
	});

	function endDrag(e) {
		if (!drag) return;
		// Щипок заканчивается, когда отпущены оба пальца.
		if ((drag.mode === 'pinch' || drag.mode === 'vzoom') && e && Object.keys(touches).length > 0) return;
		var d = drag;
		drag = null;
		if (d.mode === 'vzoom') { if (S.zoom < 1.05) S.zoom = 1; renderStage(); return; }
		$('ctor-guide-v').hidden = true;
		$('ctor-guide-h').hidden = true;
		zoneGuide(false);
		if (d.mode === 'zone-maybe') {
			if (S.sel) { S.sel = null; refresh(true); }
			return;
		}
		if (d.mode === 'zone' || d.mode === 'zrot') {
			hintDone();
			commit();
			refresh(true);
			return;
		}
		if (JSON.stringify(d.o) !== d.start) commit();
		else if (d.mode === 'move' && d.was) tapEdit(d.o);
		refresh(S.panel === 'layers');
	}
	/* Телефон: повторное касание выбранного объекта открывает его настройки в шторке. */
	function tapEdit(o) {
		if (!isPhone()) return;
		setPanel(o.type === 'text' ? 'text' : (o.type === 'tpl' ? 'tpl' : 'upload'));
		sheet(true);
	}
	view.addEventListener('pointerup', endDrag);
	view.addEventListener('pointercancel', endDrag);

	/* Рамка горизонтально/вертикально: объекты остаются на месте относительно центра. */
	function toggleLand() {
		var d0 = dims(S.zone);
		var s = zt(S.zone);
		s.land = !s.land;
		S.zt[S.zone] = s;
		var d1 = dims(S.zone);
		zoneObjs().forEach(function (o) {
			o.x += (d1.w - d0.w) / 2;
			o.y += (d1.h - d0.h) / 2;
			// Помещается в новую рамку — подвинуть внутрь, чтобы не было ложного «за рамкой».
			var b = bbox(o);
			if (b.w <= d1.w && b.h <= d1.h) {
				if (b.x < 0) o.x -= b.x;
				if (b.y < 0) o.y -= b.y;
				if (b.x + b.w > d1.w) o.x -= b.x + b.w - d1.w;
				if (b.y + b.h > d1.h) o.y -= b.y + b.h - d1.h;
			}
		});
		clampZone(S.zone);
		hintDone();
		commit();
		refresh(true);
	}

	/* Подсказка у рамки — пока человек сам её не сдвинул или не закрыл. */
	var HINT = 'podval_ctor_hint';
	function hintSeen() { try { return !!localStorage.getItem(HINT); } catch (e) { return true; } }
	function hintDone() { try { localStorage.setItem(HINT, '1'); } catch (e) { /* ignore */ } renderHint(); }
	function renderHint() {
		var el = $('ctor-zone-hint');
		if (!el) return;
		// Телефон: не на старте, а после первого объекта и одной строкой — без поворота и горизонтали.
		var phone = isPhone();
		var show = S.frame && movable(S.zone) && !hintSeen() && !!G.size && (!phone || (!sheetOpen() && visible().length > 0));
		el.hidden = !show;
		if (!show) return;
		var key = phone ? 'zone_hint_m' : 'zone_hint';
		if (el.dataset.key !== key) { el.innerHTML = ''; el.dataset.key = key; }
		if (!el.firstChild) el.innerHTML = '<p>' + esc(t(key)) + '</p><button type="button" class="pp-btn pp-btn--secondary pp-btn--s" data-hint-ok>' + esc(t('hint_ok')) + '</button>';
		var f = frameGeo(S.zone);
		var a = f.rot * Math.PI / 180;
		var hw = (f.w * Math.abs(Math.cos(a)) + f.h * Math.abs(Math.sin(a))) / 2 * G.size;
		var hh = (f.w * Math.abs(Math.sin(a)) + f.h * Math.abs(Math.cos(a))) / 2 * G.size;
		var cw = canvas.clientWidth;
		var w = el.offsetWidth || 240;
		var left = f.cx * G.size + hw + 20;
		var top = f.cy * G.size - hh;
		if (G.left + left + w + 8 > cw) left = f.cx * G.size - hw - 20 - w;
		if (G.left + left < 8) {
			// Сбоку места нет (телефон) — под рамкой, в пределах холста.
			left = clamp(f.cx * G.size - w / 2, 8 - G.left, cw - 8 - w - G.left);
			top = Math.min(f.cy * G.size + hh + 16, canvas.clientHeight - 8 - el.offsetHeight - G.top);
		}
		el.style.left = left + 'px';
		el.style.top = top + 'px';
	}

	/* Колесо с Ctrl — масштаб вида. */
	canvas.addEventListener('wheel', function (e) {
		if (!e.ctrlKey) return;
		e.preventDefault();
		zoomBy(e.deltaY < 0 ? 1 : -1);
	}, { passive: false });

	var ZOOMS = [1, 1.25, 1.5, 2, 3];
	function zoomBy(d) {
		var i = ZOOMS.indexOf(S.zoom);
		S.zoom = ZOOMS[clamp((i < 0 ? 0 : i) + d, 0, ZOOMS.length - 1)];
		renderStage();
	}

	/* Телефон, «Слово из фото»: в шторке — слово и лента букв; тап по букве открывает
	   кадр на весь экран, «Готово» возвращает в шторку и выбирает следующую пустую букву. */
	var ltSkip = false;
	function ltFull(on) {
		var box = $('tplb-letters');
		if (!box) return;
		box.classList.toggle('is-ltfull', !!on);
		root.classList.toggle('is-ltfull', !!on);
		var done = $('ctor-ltdone');
		if (done) done.hidden = !on;
		if (!on) stageAnim();
	}
	root.addEventListener('click', function (e) {
		if (!isPhone() || ltSkip) return;
		if (e.target.closest('#tplb-letters [data-lt]') && !root.classList.contains('is-ltfull')) ltFull(true);
	}, true);
	function ltDone() {
		ltFull(false);
		var tabs = Array.prototype.slice.call(document.querySelectorAll('#tplb-letters [data-lt]'));
		var cur = -1;
		tabs.forEach(function (b, i) { if (b.getAttribute('aria-selected') === 'true') cur = i; });
		for (var k = 1; k <= tabs.length; k++) {
			var b = tabs[(cur + k) % tabs.length];
			var st = b.querySelector('.tplb-lt__st');
			if (st && !st.classList.contains('is-ok') && !st.classList.contains('is-now') && st.textContent.indexOf('%') < 0) {
				ltSkip = true;
				b.click();
				ltSkip = false;
				return;
			}
		}
	}

	/* ═══════════ события интерфейса ═══════════ */

	root.addEventListener('click', function (e) {
		var b;
		if ((b = e.target.closest('[data-msheet]'))) { toggleSheet(b.dataset.panel); return; }
		if ((b = e.target.closest('.ctor-dock__back, [data-hub]'))) { setPanel(b.dataset.hub || 'design'); return; }
		if (e.target.closest('[data-sheet-close]')) { sheet(false); return; }
		if ((b = e.target.closest('.ctor-rail [data-panel]'))) {
			// «Шаблоны» при шаблоне на изделии — в его настройки; из настроек — к списку.
			var rp = b.dataset.panel;
			if (rp === 'templates' && tplObj() && S.panel !== 'tpl') rp = 'tpl';
			setPanel(rp); syncMnav(); return;
		}
		if ((b = e.target.closest('[data-zone]'))) { if (frameEdit) { frameEdit = false; root.classList.remove('is-frame-edit'); } S.zone = b.dataset.zone; S.zoom = 1; if (S.sel && zoneOf(S.sel) !== S.zone) S.sel = null; if (isSleeve(S.zone) && (S.panel === 'templates' || S.panel === 'tpl')) setPanel('design'); refresh(true); return; }
		if ((b = e.target.closest('#ctor-objbar [data-act]'))) { act(b.dataset.act); return; }
		if ((b = e.target.closest('[data-tpl-pick]'))) { tplPlace(b.dataset.tplPick); return; }
		if ((b = e.target.closest('[data-tpl-group]'))) { tplGroup = b.dataset.tplGroup; renderPanel('templates'); return; }
		if ((b = e.target.closest('[data-tpl-reset]'))) {
			// Сброс стирает фото и надписи шаблона — первое нажатие переспрашивает.
			var rl = b.querySelector('span');
			if (!b.classList.contains('is-confirm')) {
				b.classList.add('is-confirm');
				rl.textContent = t('tpl.reset_q');
				setTimeout(function () { if (b.isConnected) { b.classList.remove('is-confirm'); rl.textContent = t('tpl.reset'); } }, 3000);
				return;
			}
			tplReset();
			return;
		}
		if (e.target.closest('[data-issues-x]')) { issuesFold(); return; }
		if (e.target.closest('[data-issues]')) {
			if (issueOpen) { issuesFold(); return; }
			// Раскрыть пояснение: если выбран объект без проблем — выбрать проблемный на этой стороне.
			var cur = selObj();
			var bad = function (x) { return !x.hidden && (needsApproval(x) || isLow(x)); };
			if (!cur || zoneOf(cur.id) !== S.zone || !bad(cur)) { var first = zoneObjs().filter(bad)[0]; if (first) S.sel = first.id; }
			issueOpen = true;
			clearTimeout(issueTimer); issueTimer = null;
			refresh(true);
			return;
		}
		if ((b = e.target.closest('[data-toast]'))) {
			var a = b.dataset.toast;
			flash = null;
			if (a === 'pick') { pickFiles(); renderToasts(); } else act(a);
			return;
		}
		if ((b = e.target.closest('[data-zoom]'))) { zoomBy(+b.dataset.zoom); return; }
		if (e.target.closest('[data-zoom-fit]')) { S.zoom = 1; stageAnim(); return; }
		if (e.target.closest('[data-zone-done]')) { setFrameEdit(false); return; }
		if (e.target.closest('#ctor-ltdone')) { ltDone(); return; }
		if (e.target.closest('[data-zone-reset]')) { delete S.zt[S.zone]; commit(); refresh(true); return; }
		if (e.target.closest('[data-zone-land]')) { toggleLand(); return; }
		if (e.target.closest('[data-hint-ok]')) { hintDone(); return; }
		if (e.target.closest('#ctor-frame')) { S.frame = !S.frame; save(); refresh(true); return; }
		if (e.target.closest('#ctor-drop')) { pickFiles(); return; }
		if ((b = e.target.closest('[data-start]'))) {
			var sa = b.dataset.start;
			if (sa === 'upload') { setPanel('upload'); pickFiles(); return; }
			setPanel(sa);
			sheet(true);
			// «Написать текст» — сразу клавиатура.
			if (sa === 'text') { var tx = $('ctor-text'); if (tx) tx.focus(); }
			return;
		}
		if ((b = e.target.closest('[data-del]'))) {
			e.stopPropagation();
			var id = b.dataset.del;
			S.uploads = S.uploads.filter(function (u) { return u.id !== id; });
			save();
			renderPanel('upload');
			return;
		}
		if ((b = e.target.closest('[data-up]'))) { var u = S.uploads.filter(function (x) { return x.id === b.dataset.up; })[0]; if (u) addImage(u); return; }
		if ((b = e.target.closest('[data-act]'))) {
			var name = b.dataset.act;
			if (name === 'pick') pickFiles();
			if (name === 'add-text') {
				var ta = $('ctor-text');
				var cur = selObj();
				var fresh = cur && cur.type === 'text';
				var o = addText(!fresh && ta && ta.value.trim() ? ta.value : '');
				setTimeout(function () { var x = $('ctor-text'); if (x) { x.focus(); x.select(); } }, 0);
				return o;
			}
			if (name === 'chart') openChart();
			if (name === 'frame') setFrameEdit(true);
			return;
		}
		if ((b = e.target.closest('#ctor-font-btn'))) { setFontOpen(!fontOpen, false); return; }
		if ((b = e.target.closest('[data-font]'))) {
			var fl = fontList();
			fontScroll = fl ? fl.scrollTop : 0;
			fontFocus = !!(fl && fl.contains(document.activeElement));
			setStyle('font', b.dataset.font);
			// Лента шрифтов на телефоне: панель не перерисовывается, пока в поле фокус.
			root.querySelectorAll('.ctor-fchip').forEach(function (c) { var on = c.dataset.font === b.dataset.font; c.classList.toggle('is-on', on); c.setAttribute('aria-selected', String(on)); });
			return;
		}
		if ((b = e.target.closest('[data-align]'))) { setStyle('align', b.dataset.align); return; }
		if (e.target.closest('[data-palmore]')) { palMore = !palMore; renderPanel('text'); return; }
		if ((b = e.target.closest('[data-qty]'))) {
			var s = b.dataset.qty;
			S.qty[s] = clamp((S.qty[s] || 0) + (+b.dataset.d), 0, 500);
			save();
			renderPanel('product');
			renderSummary();
			return;
		}
		if ((b = e.target.closest('[data-hide]'))) { var oh = findObj(b.dataset.hide); if (oh) { oh.hidden = !oh.hidden; if (oh.hidden && S.sel === oh.id) S.sel = null; commit(); refresh(true); } return; }
		if ((b = e.target.closest('[data-lock]'))) { var ol = findObj(b.dataset.lock); if (ol) { ol.locked = !ol.locked; commit(); refresh(true); } return; }
		if ((b = e.target.closest('[data-tdel]'))) { S.sel = b.dataset.tdel; act('delete'); return; }
		if ((b = e.target.closest('[data-layer]'))) { S.sel = b.dataset.layer; refresh(true); return; }
		if ((b = e.target.closest('#ctor-more'))) { toggleBreakdown(); return; }
		if ((b = e.target.closest('#ctor-note-btn'))) { toggleNote(); return; }
		if ((b = e.target.closest('[data-note-done]'))) { toggleNote(false); $('ctor-note-btn').focus(); return; }
		if ((b = e.target.closest('#ctor-cart'))) {
			if (isPhone() && hasPrint() && !quote().n) { setPanel('product'); sheet(true); return; }
			toCart();
			return;
		}
	});

	root.addEventListener('keydown', function (e) {
		var b = e.target.closest && e.target.closest('[data-up]');
		if (b && (e.key === 'Enter' || e.key === ' ') && e.target === b) { e.preventDefault(); b.click(); }
	});

	root.addEventListener('change', function (e) {
		var el = e.target;
		if (el.name === 'ctor-color' || el.name === 'ctor-color-m') { S.color = el.value; save(); renderColors(); renderStage(); renderSummary(); if (tplObj() && tplApi()) tplApi().color(tplColor()); return; }
		if (el.name === 'ctor-model') { S.model = el.value; Object.keys(S.qty).forEach(function (k) { if (!sizeAvailable(k)) delete S.qty[k]; }); Object.keys(S.zt).forEach(clampZone); save(); renderStage(); renderPanel('product'); renderSummary(); return; }
		if (el.name === 'ctor-tcolor' || el.id === 'ctor-tcolor-c') { setStyle('color', el.value); return; }
		if (el.name === 'ctor-scolor' || el.id === 'ctor-scolor-c') { setStyle('sc', el.value); return; }
		if (el.id === 'ctor-ls') { setStyle('ls', Math.round(parseFloat(el.value) * 100) / 100); return; }
		if (el.id === 'ctor-stroke') { setStyle('stroke', el.checked); return; }
		if (el.id === 'ctor-nobg') { var on = selObj(); if (on && on.type === 'image' && !!on.nobg !== el.checked) act('nobg'); return; }
		if (el.id === 'ctor-file') { handleFiles(el.files); el.value = ''; return; }
		if (el.id === 'ctor-text') { commit(); if (S.panel === 'layers') renderPanel(); }
	});

	root.addEventListener('input', function (e) {
		if (e.target.id !== 'ctor-text') return;
		var o = selObj();
		if (!o || o.type !== 'text') {
			// Телефон: надпись появляется на футболке с первой буквы, без «Добавить надпись».
			if (!isPhone() || !e.target.value.trim()) return;
			keepText = true;
			addText(e.target.value);
			keepText = false;
			return;
		}
		o.text = e.target.value || ' ';
		reflow(o, zoneOf(o.id));
		renderStage();
		renderSummary();
		syncTextList(o);
	});
	/* Живой предпросмотр без записи в историю: цвет из пипетки и интервал. */
	root.addEventListener('input', function (e) {
		var id = e.target.id;
		if (id !== 'ctor-tcolor-c' && id !== 'ctor-scolor-c' && id !== 'ctor-ls') return;
		var o = selObj();
		var val = id === 'ctor-ls' ? Math.round(parseFloat(e.target.value) * 100) / 100 : e.target.value;
		var key = id === 'ctor-ls' ? 'ls' : (id === 'ctor-tcolor-c' ? 'color' : 'sc');
		if (id === 'ctor-ls') { var out = $('ctor-ls-v'); if (out) out.textContent = lsLabel(val); }
		if (o && o.type === 'text') {
			o[key] = val;
			if (key === 'ls') reflow(o, zoneOf(o.id));
			renderStage();
		}
	});
	function lsLabel(v) { return (v > 0 ? '+' : '') + Math.round(v * 100) + '%'; }
	/* Подпись строки в списке надписей — без перерисовки всей панели. */
	function syncTextList(o) {
		var b = document.querySelector('.ctor-tx__item[data-layer="' + o.id + '"] b');
		var first = o.text.split('\n')[0] || ' ';
		if (b) b.textContent = first;
		var del = document.querySelector('[data-tdel="' + o.id + '"]');
		if (del) del.setAttribute('aria-label', t('text.remove', first));
	}

	function setStyle(key, val) {
		var o = selObj();
		if (o && o.type === 'text') {
			o[key] = val;
			if (key === 'align' && !o.locked) alignTo(o, val, zoneOf(o.id));
			if (key === 'font' || key === 'ls') reflow(o, zoneOf(o.id));
			if (key === 'font' && document.fonts) { var nf = fontOf(o); document.fonts.load(nf.weight + ' 40px "' + nf.family + '"', 'АБВабвABCabc').catch(function () {}); }
			commit();
		}
		S.style[key] = val;
		refresh(true);
	}

	/* Пожелания к заказу: всплывающее поле у кнопки «В корзину». */
	function toggleNote(force) {
		var box = $('ctor-note');
		if (!box) return;
		var open = typeof force === 'boolean' ? force : box.hidden;
		box.hidden = !open;
		$('ctor-note-btn').setAttribute('aria-expanded', String(open));
		if (open) { var ta = $('ctor-note-text'); ta.value = S.note || ''; ta.focus(); }
	}
	function renderNote() {
		var btn = $('ctor-note-btn');
		if (!btn) return;
		var has = !!(S.note || '').trim();
		btn.classList.toggle('is-filled', has);
		btn.title = has ? S.note.trim() : '';
	}
	root.addEventListener('input', function (e) {
		if (e.target.id !== 'ctor-note-text' && e.target.id !== 'ctor-note-m') return;
		S.note = e.target.value.slice(0, 1000);
		save();
		renderNote();
	});

	function toggleBreakdown(force) {
		var box = $('ctor-breakdown');
		var open = typeof force === 'boolean' ? force : box.hidden;
		box.hidden = !open;
		$('ctor-more').setAttribute('aria-expanded', String(open));
	}
	document.addEventListener('click', function (e) {
		if (!$('ctor-breakdown').hidden && !e.target.closest('.ctor-summary__price')) toggleBreakdown(false);
		if (fontOpen && !e.target.closest('.ctor-fsel')) setFontOpen(false);
		var nb = $('ctor-note');
		if (nb && !nb.hidden && !e.target.closest('.ctor-note')) toggleNote(false);
	});
	root.addEventListener('scroll', function (e) { if (e.target.id === 'ctor-font-list') fontScroll = e.target.scrollTop; }, true);
	/* Клавиатура в списке шрифтов: стрелки, Home/End, Enter/пробел — выбрать, Esc — закрыть. */
	root.addEventListener('keydown', function (e) {
		var btn = e.target.id === 'ctor-font-btn';
		var opt = e.target.closest && e.target.closest('.ctor-fsel__opt');
		if (btn && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) { e.preventDefault(); setFontOpen(true, true); return; }
		if (!opt) { if (btn && e.key === 'Escape' && fontOpen) { e.preventDefault(); setFontOpen(false); } return; }
		var opts = [].slice.call(fontList().querySelectorAll('[role="option"]'));
		var i = opts.indexOf(opt);
		var to = null;
		if (e.key === 'ArrowDown') to = opts[Math.min(opts.length - 1, i + 1)];
		else if (e.key === 'ArrowUp') to = opts[Math.max(0, i - 1)];
		else if (e.key === 'Home') to = opts[0];
		else if (e.key === 'End') to = opts[opts.length - 1];
		else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); opt.click(); return; }
		else if (e.key === 'Escape' || e.key === 'Tab') { if (e.key === 'Escape') e.preventDefault(); setFontOpen(false); var fb = $('ctor-font-btn'); if (fb && e.key === 'Escape') fb.focus(); return; }
		if (to) { e.preventDefault(); to.focus(); }
	});

	function openChart() {
		var el = document.getElementById('ctor-size-chart');
		if (!el) return;
		el.classList.add('is-open');
		document.body.style.overflow = 'hidden';
	}

	document.addEventListener('keydown', function (e) {
		var tag = (e.target.tagName || '').toLowerCase();
		var typing = tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable;
		if (!typing && e.target.closest && e.target.closest('.ctor-fsel')) return;
		var mod = e.ctrlKey || e.metaKey;
		if (mod && (e.key === 'z' || e.key === 'Z' || e.key === 'я' || e.key === 'Я') && !typing) { e.preventDefault(); if (e.shiftKey) redo(); else undo(); return; }
		if (mod && (e.key === 'y' || e.key === 'н') && !typing) { e.preventDefault(); redo(); return; }
		if (e.key === 'Escape' && $('ctor-note') && !$('ctor-note').hidden) { toggleNote(false); $('ctor-note-btn').focus(); return; }
		if (typing) return;
		var o = selObj();
		if (e.key === 'Escape' && sheetOpen()) { sheet(false); return; }
		if (e.key === 'Escape') { if (!$('ctor-breakdown').hidden) toggleBreakdown(false); else if (S.sel) { S.sel = null; refresh(true); } return; }
		if (!o || zoneOf(o.id) !== S.zone) return;
		if (mod && (e.key === 'd' || e.key === 'в')) { e.preventDefault(); act('duplicate'); return; }
		if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); act('delete'); return; }
		var step = e.shiftKey ? 1 : 0.1;
		var dx = { ArrowLeft: -step, ArrowRight: step }[e.key] || 0;
		var dy = { ArrowUp: -step, ArrowDown: step }[e.key] || 0;
		if ((dx || dy) && !o.locked) {
			e.preventDefault();
			o.x += dx; o.y += dy;
			commit();
			refresh(S.panel === 'layers');
		}
	});

	/* Перетаскивание файлов на холст и в панель. */
	var dragDepth = 0;
	window.addEventListener('dragover', function (e) { e.preventDefault(); });
	window.addEventListener('drop', function (e) { e.preventDefault(); });
	root.addEventListener('dragenter', function (e) {
		if (!e.dataTransfer || [].indexOf.call(e.dataTransfer.types || [], 'Files') < 0) return;
		dragDepth++;
		$('ctor-zone').classList.add('is-over');
		var d = root.querySelector('.ctor-up__drop');
		if (d) d.classList.add('is-over');
	});
	root.addEventListener('dragleave', function () {
		dragDepth = Math.max(0, dragDepth - 1);
		if (!dragDepth) clearOver();
	});
	root.addEventListener('drop', function (e) {
		dragDepth = 0;
		clearOver();
		if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) handleFiles(e.dataTransfer.files);
	});
	function clearOver() {
		$('ctor-zone').classList.remove('is-over');
		var d = root.querySelector('.ctor-up__drop');
		if (d) d.classList.remove('is-over');
	}

	/* ═══════════ в корзину ═══════════ */

	var busyCart = false;

	function loadImg(src) {
		return new Promise(function (resolve) {
			var im = new Image();
			im.onload = function () { resolve(im); };
			im.onerror = function () { resolve(null); };
			im.src = src;
		});
	}

	/* PNG зоны: мокап (перед и спина — вся ткань, рукав — вокруг рамки) + объекты.
	   Для дизайнера и картинки строки в корзине. */
	function renderZonePng(zkey) {
		var z = ZMAP[zkey];
		var c = colorDef();
		var gs = garmentSrc(z, c);
		var OUT = 900;
		var g0 = geo(zkey);
		var f = frameGeo(zkey);
		var area = g0.body || { x: f.cx - f.w * 0.75, y: f.cy - f.h * 0.75, w: f.w * 1.5, h: f.h * 1.5 };
		var side = Math.max(area.w, area.h) * 1.06;
		var ox = area.x + area.w / 2 - side / 2;
		var oy = area.y + area.h / 2 - side / 2;
		var px = OUT / side; // пикселей превью на долю вида
		var list = visible(zkey);
		return loadImg(gs.src).then(function (shirt) {
			var cv = document.createElement('canvas');
			cv.width = cv.height = OUT;
			var g = cv.getContext('2d');
			g.fillStyle = '#f3f2ee';
			g.fillRect(0, 0, OUT, OUT);
			if (shirt) {
				var N = shirt.naturalWidth || 800;
				var layer = document.createElement('canvas');
				layer.width = layer.height = N;
				var lg = layer.getContext('2d');
				var flip = function () { if (z.mirror) { lg.translate(N, 0); lg.scale(-1, 1); } };
				flip();
				lg.drawImage(shirt, 0, 0, N, N);
				if (gs.tone === 'white' && lower(c.hex) !== '#ffffff') {
					lg.setTransform(1, 0, 0, 1, 0, 0);
					lg.globalCompositeOperation = 'multiply';
					lg.fillStyle = c.hex;
					lg.fillRect(0, 0, N, N);
					lg.globalCompositeOperation = 'destination-in';
					flip();
					lg.drawImage(shirt, 0, 0, N, N);
				}
				g.drawImage(layer, ox * N, oy * N, side * N, side * N, 0, 0, OUT, OUT);
			}
			var ppc = f.u * px;
			var W = f.d.w * ppc;
			var H = f.d.h * ppc;
			g.save();
			g.translate((f.cx - ox) * px, (f.cy - oy) * px);
			g.rotate(f.rot * Math.PI / 180);
			g.translate(-W / 2, -H / 2);
			return list.reduce(function (pr, o) {
				return pr.then(function () {
					var u = upOf(o);
					var draw = o.type === 'image' ? loadImg(srcOf(o)) : Promise.resolve(null);
					return draw.then(function (im) {
						g.save();
						g.translate((o.x + o.w / 2) * ppc, (o.y + o.h / 2) * ppc);
						g.rotate((o.rot || 0) * Math.PI / 180);
						var w = o.w * ppc;
						var h = o.h * ppc;
						if (o.type === 'image') {
							if (im) g.drawImage(im, -w / 2, -h / 2, w, h);
							else { g.fillStyle = 'rgba(128,128,128,.4)'; g.fillRect(-w / 2, -h / 2, w, h); }
						} else {
							var ft = fontOf(o);
							var fs = o.fs * ppc;
							g.font = ft.weight + ' ' + fs + 'px "' + ft.family + '"';
							g.textBaseline = 'middle';
							g.textAlign = o.align;
							var lines = o.text.split('\n');
							var x = o.align === 'left' ? -w / 2 : (o.align === 'right' ? w / 2 : 0);
							var ls = (o.ls || 0) * fs;
							lines.forEach(function (l, i) {
								var y = -h / 2 + fs * 1.05 * (i + 0.5);
								if (o.stroke) { g.lineJoin = 'round'; g.lineWidth = fs * 0.16; g.strokeStyle = strokeOf(o); drawLine(g, 'strokeText', l, x, y, ls, o.align); }
								g.fillStyle = o.color;
								drawLine(g, 'fillText', l, x, y, ls, o.align);
							});
						}
						g.restore();
					});
				});
			}, Promise.resolve()).then(function () {
				if (S.frame) {
					g.setLineDash([8, 6]);
					g.strokeStyle = 'rgba(128,128,128,.7)';
					g.lineWidth = 1.5;
					g.strokeRect(0, 0, W, H);
				}
				g.restore();
				return new Promise(function (resolve) {
					try { cv.toBlob(function (b) { resolve(b); }, 'image/png'); } catch (e) { resolve(null); }
				});
			});
		});
	}

	/* Строка с межбуквенным интервалом: через ctx.letterSpacing, а где его нет — по буквам.
	   Интервал стоит и после последней буквы, как в CSS, чтобы совпадал размер на экране. */
	function drawLine(g, fn, line, x, y, ls, align) {
		if (!ls) { g[fn](line, x, y); return; }
		if ('letterSpacing' in g) { g.letterSpacing = ls + 'px'; g[fn](line, x, y); g.letterSpacing = '0px'; return; }
		var cs = chars(line);
		var total = 0;
		cs.forEach(function (ch) { total += g.measureText(ch).width + ls; });
		var cx = align === 'left' ? x : (align === 'right' ? x - total : x - total / 2);
		var keep = g.textAlign;
		g.textAlign = 'left';
		cs.forEach(function (ch) { g[fn](ch, cx, y); cx += g.measureText(ch).width + ls; });
		g.textAlign = keep;
	}

	function post(data) {
		return fetch(C.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' }).then(function (r) { return r.json(); });
	}

	function uploadPreview(blob, zkey) {
		if (!blob) return Promise.resolve(0);
		var fd = new FormData();
		fd.append('action', 'podval_upload_print');
		fd.append('_wpnonce', C.nonce);
		fd.append('podval_is_placement', '1');
		fd.append('podval_print_file', new File([blob], 'maket-' + zkey + '.png', { type: 'image/png' }));
		return post(fd).then(function (r) { return r && r.success ? r.data.id : 0; }, function () { return 0; });
	}

	function layoutJson() {
		var out = {};
		ZONES.forEach(function (z) {
			var list = visible(z.key);
			if (!list.length) return;
			out[z.key] = list.map(function (o) {
				var item = { type: o.type, x: r1(o.x * 10) / 10, y: r1(o.y * 10) / 10, w: r1(o.w * 10) / 10, h: r1(o.h * 10) / 10, rot: o.rot || 0, size: objFormat(o) };
				if (o.type === 'image') {
					var u = upOf(o) || {};
					item.file = u.fileId || 0;
					item.name = u.name || '';
					item.dpi = dpiOf(o);
					if (o.nobg) item.nobg = 1;
				} else {
					item.text = o.text;
					item.font = fontOf(o).label;
					item.color = o.color;
					item.stroke = !!o.stroke;
					if (o.stroke) item.sc = strokeOf(o);
					item.ls = o.ls || 0;
					item.align = o.align;
				}
				return item;
			});
		});
		return out;
	}

	function toCart() {
		if (busyCart) return;
		// Шаг 1 шаблонов: слой можно настроить и посмотреть, заказ — следующим шагом.
		if (tplObj()) { toast('warning', t('tpl.cart_t'), t('tpl.cart'), '', ''); return; }
		busyCart = true;
		var btn = $('ctor-cart');
		var label = btn.querySelector('span');
		var old = label.textContent;
		// Пока кладём — крутилка на кнопке (текст остаётся для чтения с экрана и не вылезает за кнопку).
		label.textContent = t('summary.adding');
		btn.classList.add('is-loading');
		btn.setAttribute('aria-busy', 'true');
		btn.disabled = true;
		var used = ZONES.filter(function (z) { return visible(z.key).length; }).map(function (z) { return z.key; });
		var fonts = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();
		fonts.then(waitCuts).then(function () {
			return Promise.all(used.map(function (k) {
				return renderZonePng(k).then(function (b) { return uploadPreview(b, k); }, function () { return 0; });
			}));
		}).then(function (ids) {
			var fd = new FormData();
			fd.append('action', 'podval_ctor_add_to_cart');
			fd.append('_wpnonce', C.nonce);
			fd.append('product_id', C.productId);
			fd.append('model', S.model);
			fd.append('color', S.color);
			Object.keys(S.qty).forEach(function (s) { if (S.qty[s]) fd.append('qty[' + s + ']', S.qty[s]); });
			fd.append('layout', JSON.stringify(layoutJson()));
			fd.append('previews', JSON.stringify(ids.filter(Boolean)));
			var offs = {};
			used.forEach(function (k) { if (moved(k)) { var s = S.zt[k]; offs[k] = { x: r1(s.x), y: r1(s.y), rot: s.rot || 0, land: s.land ? 1 : 0 }; } });
			fd.append('offsets', JSON.stringify(offs));
			fd.append('frame', S.frame ? '1' : '');
			fd.append('approve', ZONES.some(function (z) { return issues(z.key).out; }) ? '1' : '');
			fd.append('comment', (S.note || '').trim());
			return post(fd);
		}).then(function (res) {
			if (!res || !res.success) throw new Error((res && res.data && res.data.message) || '');
			Object.keys(S.objs).forEach(function (k) { S.objs[k] = []; });
			S.sel = null;
			hist = { undo: [], redo: [], cur: snap() };
			try {
				localStorage.setItem(STORE, JSON.stringify({ v: 1, model: S.model, color: S.color, qty: {}, objs: S.objs, zt: S.zt, frame: S.frame, uploads: JSON.parse(localStorage.getItem(STORE) || '{}').uploads || [] }));
			} catch (e) { /* ignore */ }
			clearTimeout(saveTimer);
			saveTimer = null;
			location.href = (res.data && res.data.url) || C.cartUrl;
		}).catch(function (err) {
			busyCart = false;
			label.textContent = old;
			btn.classList.remove('is-loading');
			btn.removeAttribute('aria-busy');
			toast('danger', t('toast.cart_t'), (err && err.message) || t('upload.net'), '', '');
			renderSummary();
		});
	}

	/* ═══════════ шрифты ═══════════ */

	/* Сразу грузим только шрифты, которые стоят в надписях и в настройке по умолчанию;
	   остальные браузер скачает сам, когда откроется список шрифтов. */
	function loadFonts() {
		if (!document.fonts) return;
		FONTS.forEach(function (f) {
			// Почерки из админки — без @font-face: регистрируем, грузится по требованию.
			if (f.url && window.FontFace) {
				try { document.fonts.add(new FontFace(f.family, 'url("' + f.url + '")', { weight: String(f.weight || 400) })); } catch (e) {}
			}
		});
		var used = {};
		used[S.style.font] = true;
		Object.keys(S.objs).forEach(function (z) { S.objs[z].forEach(function (o) { if (o.type === 'text') used[o.font] = true; }); });
		var jobs = FONTS.filter(function (f) { return used[f.family]; }).map(function (f) {
			// Образец с кириллицей: иначе грузится только латинский файл (unicode-range).
			return document.fonts.load(f.weight + ' 40px "' + f.family + '"', 'АБВабвABCabc').catch(function () {});
		});
		Promise.all(jobs).then(refitTexts);
		document.fonts.addEventListener('loadingdone', refitTexts);
	}
	function refitTexts() {
		Object.keys(S.objs).forEach(function (z) { S.objs[z].forEach(function (o) { if (o.type === 'text') reflow(o, z); }); });
		hist.cur = snap();
		if (!drag) refresh(false);
	}

	/* ═══════════ старт ═══════════ */

	load();
	prefill();
	if (!totalQty()) {
		var first = C.sizes.indexOf('M') > -1 && sizeAvailable('M') ? 'M' : C.sizes.filter(sizeAvailable)[0];
		if (first) S.qty[first] = 1;
	}
	hist.cur = snap();
	syncHistory();
	renderColors();
	renderNote();
	setPanel(S.panel);
	refresh(false);
	loadFonts();
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { setTimeout(tplBoot, 0); });
	else setTimeout(tplBoot, 0);
	syncSumHeight();
	if (window.ResizeObserver) new ResizeObserver(syncSumHeight).observe(root.querySelector('.ctor-summary'));
	if (window.ResizeObserver) new ResizeObserver(function () { renderStage(); }).observe(canvas);
	else window.addEventListener('resize', renderStage);
	window.addEventListener('pagehide', function () { if (saveTimer) saveNow(); });
}());
