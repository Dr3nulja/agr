{{--
    График показаний прибора: месяц с 1 по 31 со стрелками, последние 7 / 10 / 30 дней или вся история.
    При наведении (или касании, или стрелками ← → с клавиатуры) — дата и показание ближайшей точки.
    initReadingCharts(root) — и для панелей, подгруженных позже.
--}}
<script>
    window.initReadingCharts = function (root) {
        var MONTHS = ['Jaanuar', 'Veebruar', 'Märts', 'Aprill', 'Mai', 'Juuni', 'Juuli', 'August', 'September', 'Oktoober', 'November', 'Detsember'];
        var W = 760, H = 240, L = 66, R = 14, T = 18, B = 30, DAY = 86400000;
        var two = function (n) { return (n < 10 ? '0' : '') + n; };

        root.querySelectorAll('.rd-chart[data-points]').forEach(function (box) {
            var points = JSON.parse(box.dataset.points).map(function (p) {
                var d = p[0].split(/[- :T]/).map(Number);
                return { t: new Date(d[0], d[1] - 1, d[2], d[3] || 0, d[4] || 0, d[5] || 0), v: Number(p[1]) };
            });
            box.removeAttribute('data-points');
            if (!points.length) return;

            var decimals = Number(box.dataset.decimals), unit = box.dataset.unit, color = box.dataset.color;
            var first = points[0].t, last = points[points.length - 1].t;
            var month = new Date(last.getFullYear(), last.getMonth(), 1);
            var mode = 'month', view = [], active = -1;
            var number = function (v, digits) {
                var parts = v.toFixed(digits).split('.');
                parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
                return parts.join('.');
            };

            box.innerHTML = '<div class="rd-chart-bar">'
                + '<button type="button" data-step="-1" title="Eelmine kuu" aria-label="Eelmine kuu">◀</button>'
                + '<button type="button" class="rd-chart-month" data-mode="month"></button>'
                + '<button type="button" data-step="1" title="Järgmine kuu" aria-label="Järgmine kuu">▶</button>'
                + '<button type="button" data-mode="7">7 päeva</button><button type="button" data-mode="10">10 päeva</button>'
                + '<button type="button" data-mode="30">30 päeva</button><button type="button" data-mode="all">Kõik</button></div>'
                + '<div class="rd-chart-plot"></div>';
            var plot = box.querySelector('.rd-chart-plot');

            function range() {
                if (mode === 'month') return [month, new Date(month.getFullYear(), month.getMonth() + 1, 1)];
                if (mode === 'all') return [first, last];
                // Последние N дней, что есть у прибора: если он давно молчит, график не пустой
                return [new Date(last.getFullYear(), last.getMonth(), last.getDate() - Number(mode) + 1), new Date(last.getFullYear(), last.getMonth(), last.getDate() + 1)];
            }

            function ticks(from, to) {
                var list = [], d;
                if (mode === 'all') {
                    for (var i = 0; i < 6; i++) {
                        d = new Date(from.getTime() + (to - from) * i / 5);
                        list.push([d, to - from > 300 * DAY ? two(d.getMonth() + 1) + '.' + d.getFullYear() : two(d.getDate()) + '.' + two(d.getMonth() + 1)]);
                        if (to - from < DAY) break;
                    }
                    return list;
                }
                // Числа месяца 1…31 — под серединой дня; если не помещаются, через одно или два
                var narrow = W < 480 ? 3 : (W < 720 ? 2 : 1);
                for (d = new Date(from), i = 0; d < to; d = new Date(d.getFullYear(), d.getMonth(), d.getDate() + 1), i++) {
                    if (mode !== '7' && mode !== '10' && i % narrow) continue;
                    list.push([new Date(d.getTime() + DAY / 2), mode === 'month' ? String(d.getDate()) : (mode === '30' ? String(d.getDate()) : two(d.getDate()) + '.' + two(d.getMonth() + 1))]);
                }
                return list;
            }

            function draw() {
                var span = range(), from = span[0], to = span[1];
                // Рисуем в реальную ширину, чтобы подписи не мельчали на телефоне
                W = Math.max(280, plot.clientWidth || 760);
                active = -1;
                box.querySelector('.rd-chart-month').textContent = MONTHS[month.getMonth()] + ' ' + month.getFullYear();
                box.querySelectorAll('[data-mode]').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.mode === mode ? 'true' : 'false'); });
                box.querySelector('[data-step="-1"]').disabled = month <= first;
                box.querySelector('[data-step="1"]').disabled = new Date(month.getFullYear(), month.getMonth() + 1, 1) > last;

                view = points.filter(function (p) { return p.t >= from && (mode === 'all' ? p.t <= to : p.t < to); });
                if (!view.length) {
                    plot.innerHTML = '<div class="rd-muted" style="padding: 40px 0; text-align: center;">Selles kuus näite pole.</div>';
                    return;
                }

                var values = view.map(function (p) { return p.v; });
                var low = Math.min.apply(null, values), high = Math.max.apply(null, values);
                var pad = high - low > 1e-9 ? (high - low) * 0.08 : Math.max(Math.abs(high) * 0.01, decimals ? 0.01 : 1);
                low -= pad; high += pad;
                var total = Math.max(to - from, 1), pw = W - L - R, ph = H - T - B;
                var axisDigits = high - low >= 100 ? 0 : (high - low >= 10 ? 1 : 3);
                view = view.map(function (p) {
                    return { t: p.t, v: p.v, x: mode === 'all' && first.getTime() === last.getTime() ? L + pw / 2 : L + (p.t - from) / total * pw, y: T + ph - (p.v - low) / (high - low) * ph };
                });

                var svg = '<svg viewBox="0 0 ' + W + ' ' + H + '" role="img" tabindex="0" aria-label="Näitude graafik">';
                [0, 0.5, 1].forEach(function (f) {
                    var y = T + ph - f * ph;
                    svg += '<line x1="' + L + '" x2="' + (W - R) + '" y1="' + y + '" y2="' + y + '" stroke="#e3e6ee"/>'
                        + '<text x="' + (L - 6) + '" y="' + (y + 4) + '" text-anchor="end" font-size="11" fill="#6b7080">' + number(low + (high - low) * f, axisDigits) + '</text>';
                });
                ticks(from, to).forEach(function (tick) {
                    svg += '<text x="' + (L + (tick[0] - from) / total * pw).toFixed(1) + '" y="' + (H - 9) + '" text-anchor="middle" font-size="11" fill="#6b7080">' + tick[1] + '</text>';
                });
                svg += '<text x="4" y="11" font-size="11" fill="#6b7080">' + unit + '</text>'
                    + '<line class="cross" y1="' + T + '" y2="' + (T + ph) + '" stroke="#9aa0b0" visibility="hidden"/>'
                    + '<polyline points="' + view.map(function (p) { return p.x.toFixed(1) + ',' + p.y.toFixed(1); }).join(' ') + '" fill="none" stroke="' + color + '" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>';
                if (view.length <= 62) {
                    view.forEach(function (p) { svg += '<circle cx="' + p.x.toFixed(1) + '" cy="' + p.y.toFixed(1) + '" r="4" fill="' + color + '" stroke="white" stroke-width="1.5"/>'; });
                }
                svg += '<circle class="dot" r="6" fill="' + color + '" stroke="white" stroke-width="2" visibility="hidden"/></svg><div class="rd-chart-tip" role="status" hidden></div>';
                plot.innerHTML = svg;

                var el = plot.querySelector('svg');
                var follow = function (event) {
                    var rect = el.getBoundingClientRect(), x = (event.clientX - rect.left) / rect.width * W, best = 0;
                    view.forEach(function (p, i) { if (Math.abs(p.x - x) < Math.abs(view[best].x - x)) best = i; });
                    show(best);
                };
                el.addEventListener('pointermove', follow);
                el.addEventListener('pointerdown', follow);
                el.addEventListener('pointerleave', function (event) { if (event.pointerType === 'mouse') hide(); });
                el.addEventListener('blur', hide);
                el.addEventListener('keydown', function (event) {
                    var move = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
                    if (!move) return;
                    event.preventDefault();
                    show(active < 0 ? view.length - 1 : Math.min(view.length - 1, Math.max(0, active + move)));
                });
            }

            function show(index) {
                active = index;
                var p = view[index], cross = plot.querySelector('.cross'), dot = plot.querySelector('.dot'), tip = plot.querySelector('.rd-chart-tip');
                cross.setAttribute('x1', p.x); cross.setAttribute('x2', p.x); cross.setAttribute('visibility', 'visible');
                dot.setAttribute('cx', p.x); dot.setAttribute('cy', p.y); dot.setAttribute('visibility', 'visible');
                tip.innerHTML = '<strong></strong><span></span>';
                tip.firstChild.textContent = number(p.v, decimals) + ' ' + unit;
                tip.lastChild.textContent = two(p.t.getDate()) + '.' + two(p.t.getMonth() + 1) + '.' + p.t.getFullYear() + ' ' + two(p.t.getHours()) + ':' + two(p.t.getMinutes());
                tip.hidden = false;
                // Подсказка сбоку от точки, не вылезая за график
                var x = p.x / W * plot.clientWidth, y = p.y / H * plot.querySelector('svg').clientHeight;
                tip.style.left = Math.max(0, x + 14 + tip.offsetWidth > plot.clientWidth ? x - 14 - tip.offsetWidth : x + 14) + 'px';
                tip.style.top = Math.max(0, y - tip.offsetHeight - 8) + 'px';
            }

            function hide() {
                active = -1;
                plot.querySelectorAll('.cross, .dot').forEach(function (e) { e.setAttribute('visibility', 'hidden'); });
                var tip = plot.querySelector('.rd-chart-tip');
                if (tip) tip.hidden = true;
            }

            box.querySelector('.rd-chart-bar').addEventListener('click', function (event) {
                var button = event.target.closest('button');
                if (!button) return;
                if (button.dataset.step) {
                    month = new Date(month.getFullYear(), month.getMonth() + Number(button.dataset.step), 1);
                    mode = 'month';
                } else {
                    mode = button.dataset.mode;
                }
                draw();
            });
            draw();
            var drawn = plot.clientWidth;
            window.addEventListener('resize', function () {
                if (!plot.isConnected || plot.clientWidth === drawn) return;
                drawn = plot.clientWidth;
                draw();
            });
        });
    };
</script>
