/* Peak Chart by Louis Studios is the design reference. */
(() => {
    // World Bank Pink Sheet monthly gold spot averages, USD per troy ounce.
    // February, April, July, August and November 2026 editions.
    const goldHistory = [
        ['2025-11', 4087], ['2025-12', 4309], ['2026-01', 4753], ['2026-02', 5020],
        ['2026-03', 4856], ['2026-04', 4721], ['2026-05', 4587], ['2026-06', 4228],
        ['2026-07', 4073], ['2026-08', 4411], ['2026-09', 4319], ['2026-10', 4105],
    ];
    const format = new Intl.NumberFormat('fa-IR');
    const formatDay = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeZone: 'UTC' });
    const formatTehranTime = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Tehran' });
    const emptySeries = [];
    const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const plotWidth = 360;
    const plotHeight = 236;
    const inset = 14;
    const span = plotWidth - 2 * inset;
    const samples = 180;
    const marketPointDuration = 500;
    const chartRevealDuration = 3000;

    function connectGoldQuote(card) {
        const status = card.querySelector('[data-quote-status]');
        const price = card.querySelector('[data-quote-price]');
        const time = card.querySelector('[data-quote-time]');
        const historyPrice = card.querySelector('[data-history-price]');
        const historyDate = card.querySelector('[data-history-date]');
        const priceFormat = new Intl.NumberFormat('fa-IR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const timeFormat = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Tehran' });
        const refreshInterval = 60000;
        const freshnessLimit = 5 * refreshInterval;
        const labels = { fresh: 'نرخ لحظه‌ای', stale: 'آخرین نرخ ثبت‌شده', history: 'نرخ لحظه‌ای در دسترس نیست' };
        let visible = false;
        let pending = false;
        let timer;
        let lastAttempt = 0;
        let quoteTime = 0;

        function setStatus(state) {
            if (status.parentElement.dataset.quoteState === state) return;
            status.parentElement.dataset.quoteState = state;
            status.textContent = labels[state];
        }

        function schedule() {
            window.clearTimeout(timer);
            if (!visible || document.hidden || pending) return;
            const delay = Math.max(0, refreshInterval - (Date.now() - lastAttempt));
            timer = window.setTimeout(refresh, delay);
        }

        async function refresh() {
            if (!visible || document.hidden || pending) return;
            lastAttempt = Date.now();
            pending = true;

            try {
                const response = await fetch(card.dataset.quoteUrl, {
                    cache: 'no-store',
                    signal: AbortSignal.timeout(8000),
                });
                if (!response.ok) throw new Error('Quote unavailable');
                const quote = await response.json();
                const receivedAt = Date.parse(quote.updatedAt);
                if (!Number.isFinite(quote.price) || quote.price <= 0 || !Number.isFinite(receivedAt)
                    || receivedAt > Date.now() + refreshInterval || receivedAt < quoteTime) {
                    throw new Error('Invalid quote');
                }

                quoteTime = receivedAt;
                price.textContent = priceFormat.format(quote.price);
                time.dateTime = quote.updatedAt;
                time.textContent = `${timeFormat.format(receivedAt)} تهران`;
                historyPrice.hidden = true;
                historyDate.hidden = true;
                price.hidden = false;
                time.hidden = false;
                setStatus(Date.now() - quoteTime <= freshnessLimit ? 'fresh' : 'stale');
            } catch {
                setStatus(quoteTime ? 'stale' : 'history');
            } finally {
                pending = false;
                schedule();
            }
        }

        const observer = new IntersectionObserver(([entry]) => {
            visible = entry.isIntersecting;
            schedule();
        });
        observer.observe(card);
        document.addEventListener('visibilitychange', schedule);
    }

    function sampleCurve(values) {
        const min = Math.min(...values);
        const max = Math.max(...values);
        const points = values.map((value) => 199 - 145 * (value - min) / (max - min || 1));
        const slopes = points.slice(1).map((y, index) => y - points[index]);
        // Steffen tangents keep the line between adjacent data points.
        const tangents = [slopes[0], ...slopes.slice(1).map((next, index) => {
            const prev = slopes[index];
            return (Math.sign(prev) + Math.sign(next)) * Math.min(Math.abs(prev), Math.abs(next), Math.abs(prev + next) / 4);
        }), slopes.at(-1)];

        return Array.from({ length: samples + 1 }, (_, index) => {
            const position = index * (points.length - 1) / samples;
            const left = Math.min(Math.floor(position), points.length - 2);
            const t = position - left;
            const a = points[left];
            const b = points[left + 1];
            const m = tangents[left];
            const n = tangents[left + 1];
            return a + t * (m + t * (3 * (b - a) - 2 * m - n + t * (2 * (a - b) + m + n)));
        });
    }

    function connectMarketHistory(card, renderSeries) {
        const select = card.querySelector('.earnix-peak__period');
        const buttons = Array.from(card.querySelectorAll('[data-market]'));
        const status = card.querySelector('[data-market-status]');
        const title = card.querySelector('.earnix-peak__title');
        const unit = card.querySelector('[data-market-unit]');
        const fallback = { loading: 'در حال دریافت داده', error: 'داده در دسترس نیست', stale: 'آخرین دادهٔ موجود', ready: 'دادهٔ روزانه', quote: 'آخرین نرخ بازار' };
        const snapshots = new Map();
        const lastAttempts = new Map();
        const pending = new Set();
        let selected = card.querySelector('[data-market][aria-pressed="true"]');
        let visible = false;
        let selectionPlayback = null;
        let pointerInside = false;
        let rotation;

        function render() {
            const market = selected.dataset.market;
            const snapshot = snapshots.get(market);
            const points = snapshot?.periods[select.value] ?? emptySeries;
            const quote = snapshot?.quote;
            const state = quote ? (quote.stale ? 'stale' : 'quote')
                : snapshot ? (snapshot.stale ? 'stale' : 'ready') : (pending.has(market) ? 'loading' : 'error');
            const label = selected.hasAttribute('data-market-quote') && state === 'ready' ? 'میانگین روزانه' : fallback[state];
            if (status.textContent !== label || status.parentElement.dataset.marketState !== state) {
                status.textContent = label;
                status.parentElement.dataset.marketState = state;
            }
            const { title: name, unit: measure, decimals } = selected.dataset;
            title.textContent = name;
            unit.textContent = measure;
            const playback = points.length > 1 ? selectionPlayback : null;
            if (playback) selectionPlayback = null;
            renderSeries(points, new Intl.NumberFormat('fa-IR', { maximumFractionDigits: Number(decimals) }), `${market}:${select.value}`, playback, quote);
        }

        async function refresh(interactive = false) {
            if (!interactive && (!visible || document.hidden)) return;
            const market = selected.dataset.market;
            const previous = snapshots.get(market);
            const needsData = !previous || previous.stale || (selected.hasAttribute('data-market-quote') && !previous.quote);
            const interval = needsData ? 60000 : 15 * 60000;
            if (pending.has(market) || Date.now() - (lastAttempts.get(market) ?? 0) < interval) return;
            lastAttempts.set(market, Date.now());
            pending.add(market);
            render();

            try {
                const url = new URL(card.dataset.marketHistoryUrl);
                url.searchParams.set('market', market);
                const timeout = market === 'tehran-stocks' ? 13000 : 10000;
                const response = await fetch(url, { cache: 'no-store', signal: AbortSignal.timeout(timeout) });
                if (!response.ok) throw new Error('Market history unavailable');
                const snapshot = await response.json();
                if (!Array.isArray(snapshot.periods?.year)) throw new Error('Invalid market history');
                snapshots.set(market, snapshot);
            } catch {
                if (previous) {
                    previous.stale = true;
                    if (previous.quote) {
                        if (previous.quote.timestamp * 1000 < Date.now() - 86400000) delete previous.quote;
                        else previous.quote.stale = true;
                    }
                }
            } finally {
                pending.delete(market);
                if (selected.dataset.market === market) render();
            }
        }

        function selectMarket(button, playback, interactive = false) {
            if (selected !== button) {
                selected.setAttribute('aria-pressed', 'false');
                selected = button;
                selected.setAttribute('aria-pressed', 'true');
                selectionPlayback = playback;
                render();
            }
            refresh(interactive);
        }

        function scheduleRotation() {
            clearTimeout(rotation);
            if (buttons.length < 2 || motion.matches || !visible || document.hidden
                || pointerInside || card.contains(document.activeElement)) return;

            rotation = setTimeout(() => {
                const next = (buttons.indexOf(selected) + 1) % buttons.length;
                selectMarket(buttons[next], 'reveal');
                scheduleRotation();
            }, 8000);
        }

        select.addEventListener('change', () => {
            selectionPlayback = 'observations';
            render();
            scheduleRotation();
        });
        buttons.forEach((button) => {
            button.addEventListener('click', () => {
                selectMarket(button, 'observations', true);
                scheduleRotation();
            });
        });
        card.addEventListener('pointerenter', (event) => {
            if (event.pointerType === 'touch') return;
            pointerInside = true;
            scheduleRotation();
        });
        card.addEventListener('pointerleave', (event) => {
            if (event.pointerType === 'touch') return;
            pointerInside = false;
            scheduleRotation();
        });
        card.addEventListener('focusin', scheduleRotation);
        card.addEventListener('focusout', (event) => {
            if (!card.contains(event.relatedTarget)) queueMicrotask(scheduleRotation);
        });

        const observer = new IntersectionObserver(([entry]) => {
            visible = entry.isIntersecting;
            refresh();
            scheduleRotation();
        });
        observer.observe(card);
        document.addEventListener('visibilitychange', () => {
            refresh();
            scheduleRotation();
        });
        motion.addEventListener('change', scheduleRotation);
        window.setInterval(refresh, 60000);
    }

    function connectBitcoinHistory(card, renderSeries) {
        const status = card.querySelector('[data-bitcoin-status]');
        const date = card.querySelector('[data-bitcoin-date]');
        const priceFormat = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 2 });
        let visible = false;
        let nextCheck = 0;

        async function refresh() {
            if (!visible || document.hidden || Date.now() < nextCheck) return;
            nextCheck = Date.now() + 900000;
            try {
                const response = await fetch(card.dataset.bitcoinUrl, { cache: 'no-store', signal: AbortSignal.timeout(10000) });
                if (!response.ok) throw new Error('Bitcoin history unavailable');
                const history = await response.json();
                const points = history.periods?.month;
                if (!Array.isArray(points) || points.length < 2) throw new Error('Invalid Bitcoin history');
                date.dateTime = points.at(-1)[0];
                date.textContent = formatDay.format(new Date(date.dateTime));
                status.textContent = history.stale ? 'آخرین دادهٔ موجود' : 'دادهٔ روزانه';
                renderSeries(points, priceFormat);
            } catch {
                status.textContent = date.dateTime ? 'آخرین دادهٔ موجود' : 'داده در دسترس نیست';
                nextCheck = Date.now() + 60000;
            }
        }

        const observer = new IntersectionObserver(([entry]) => {
            visible = entry.isIntersecting;
            refresh();
        });
        observer.observe(card);
        document.addEventListener('visibilitychange', refresh);
        window.setInterval(refresh, 60000);
    }

    function initializeDeck(deck, setChartFront) {
        const desktop = window.matchMedia('(min-width: 1180px)');
        const order = ['market', 'gold', 'bitcoin'];
        let current = 0;
        let visible = false;
        let pointerInside = false;
        let rotation;
        let hovered = null;
        let origin = null;
        let focused = null;
        let frontChart;

        function updateFront() {
            const manual = hovered ?? focused;
            const front = desktop.matches ? manual ?? order[current] : 'market';
            deck.dataset.peakFront = front;
            deck.toggleAttribute('data-peak-auto', desktop.matches && !manual);

            const nextChart = visible && !document.hidden ? setChartFront.get(front) : undefined;
            if (frontChart === nextChart) return;
            frontChart?.(false);
            frontChart = nextChart;
            frontChart?.(true);
        }

        function scheduleRotation() {
            clearTimeout(rotation);
            if (!desktop.matches || motion.matches || !visible || document.hidden
                || pointerInside || deck.contains(document.activeElement)) return;

            rotation = setTimeout(() => {
                current = (current + 1) % order.length;
                updateFront();
                scheduleRotation();
            }, 15000);
        }

        function resetHover() {
            hovered = null;
            origin = null;
            updateFront();
        }

        deck.addEventListener('pointermove', (event) => {
            if (!desktop.matches || event.pointerType === 'touch') return;
            // Keep the original hit area active while the card moves away from the pointer.
            if (origin && event.clientX >= origin.left && event.clientX <= origin.right
                && event.clientY >= origin.top && event.clientY <= origin.bottom) return;

            const card = event.target.closest('[data-earnix-peak]');
            const name = card?.dataset.earnixPeak;
            if (hovered && name === hovered) return;
            if (!name || name === order[current]) {
                resetHover();
                return;
            }

            hovered = name;
            origin = card.getBoundingClientRect();
            updateFront();
        });

        deck.addEventListener('pointerenter', () => {
            pointerInside = true;
            scheduleRotation();
        });
        deck.addEventListener('pointerleave', () => {
            pointerInside = false;
            resetHover();
            scheduleRotation();
        });
        deck.addEventListener('focusin', (event) => {
            scheduleRotation();
            if (!event.target.matches(':focus-visible')) return;
            focused = event.target.closest('[data-earnix-peak]')?.dataset.earnixPeak ?? null;
            hovered = null;
            origin = null;
            updateFront();
        });
        deck.addEventListener('focusout', (event) => {
            if (deck.contains(event.relatedTarget)) return;
            focused = null;
            updateFront();
            // Let the browser finish moving focus before checking whether it left the deck.
            queueMicrotask(scheduleRotation);
        });
        desktop.addEventListener('change', () => {
            focused = null;
            resetHover();
            scheduleRotation();
        });
        document.addEventListener('visibilitychange', () => {
            updateFront();
            scheduleRotation();
        });
        motion.addEventListener('change', scheduleRotation);
        new IntersectionObserver(([entry]) => {
            visible = entry.isIntersecting;
            updateFront();
            scheduleRotation();
        }).observe(deck);
        updateFront();
    }

    function connectCardSpray(card) {
        const spray = card.querySelector(':scope > .earnix-peak__spray') ?? document.createElement('div');
        spray.className = 'earnix-peak__spray';
        spray.setAttribute('aria-hidden', 'true');
        const particles = Array.from({ length: 30 }, () => document.createElement('span'));
        spray.replaceChildren(...particles);
        card.prepend(spray);

        let running = false;
        function rise(particle, stagger = false) {
            const duration = 3200 + Math.random() * 3400;
            const opacity = .46 + Math.random() * .44;
            const firstDrift = Math.random() * 32 - 16;
            const secondDrift = Math.random() * 40 - 20;

            particle.style.setProperty('--peak-particle-x', `${8 + Math.random() * 84}%`);
            particle.style.setProperty('--peak-particle-size', `${1.4 + Math.random() * 1.8}px`);

            // Sample a new trajectory every time this particle emerges from the bottom.
            const flight = particle.animate([
                { transform: 'translateY(0)', opacity: 0 },
                {
                    transform: `translate(${firstDrift}px, -${19 + Math.random() * 14}%)`,
                    opacity,
                    offset: .19 + Math.random() * .17,
                },
                {
                    transform: `translate(${secondDrift}px, -${57 + Math.random() * 20}%)`,
                    opacity: opacity * (.58 + Math.random() * .42),
                    offset: .52 + Math.random() * .2,
                },
                { transform: `translate(${Math.random() * 32 - 16}px, -100%)`, opacity: 0 },
            ], {
                duration,
                delay: stagger ? -Math.random() * duration : Math.random() * 560,
                easing: 'cubic-bezier(.27, .16, .64, .86)',
            });
            flight.onfinish = () => {
                if (running) rise(particle);
            };
        }

        function update() {
            const enabled = !motion.matches && spray.offsetHeight > 0;
            if (running === enabled) return;
            running = enabled;
            if (running) {
                particles.forEach(particle => rise(particle, true));
            } else {
                spray.getAnimations({ subtree: true }).forEach(flight => {
                    flight.onfinish = null;
                    flight.cancel();
                });
            }
        }

        new ResizeObserver(update).observe(spray);
        motion.addEventListener('change', update);
        update();
    }

    function initialize(card) {
        const historical = card.hasAttribute('data-gold-history');
        const plot = card.querySelector('.earnix-peak__plot');
        const input = card.querySelector('.earnix-peak__points');
        const line = card.querySelector('.earnix-peak__line');
        const area = card.querySelector('.earnix-peak__area');
        const dot = card.querySelector('.earnix-peak__dot');
        const spray = document.createElementNS(dot.namespaceURI, 'g');
        spray.setAttribute('class', 'earnix-peak__chart-spray');
        spray.setAttribute('aria-hidden', 'true');
        dot.before(spray);
        const guide = card.querySelector('.earnix-peak__guide');
        const tooltip = card.querySelector('.earnix-peak__tooltip');
        const tooltipValue = tooltip.querySelector('strong');
        const tooltipLabel = tooltip.querySelector('span');
        const headline = card.querySelector('.earnix-peak__value');
        const marketDate = card.querySelector('[data-market-date]');
        let points = emptySeries;
        let curve = [];
        let numberFormat = format;
        let active = null;
        let frame = 0;
        let playbackPosition = null;
        let marketSeriesKey = null;
        let front = false;

        function pointLabel(index) {
            const date = new Date(points[index][0]);
            if (!historical) return formatDay.format(date);
            const start = new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth(), 1));
            const end = new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + 1, 0));
            return formatDay.format(start) + ' تا ' + formatDay.format(end);
        }

        function curveY(position) {
            const offset = position * samples;
            const base = Math.floor(offset);
            return curve[base] + (offset - base) * (curve[Math.min(base + 1, samples)] - curve[base]);
        }

        function updateMarker() {
            if (points.length < 2) return;
            const index = active ?? points.length - 1;
            const position = playbackPosition ?? index / (points.length - 1);
            const x = inset + span * position;
            const y = curveY(position);
            dot.setAttribute('cx', x);
            dot.setAttribute('cy', y);
            dot.setAttribute('visibility', 'visible');
            guide.setAttribute('visibility', active === null ? 'hidden' : 'visible');
            tooltip.hidden = active === null;
            if (active === null) return;

            guide.setAttribute('x1', x);
            guide.setAttribute('x2', x);
            guide.setAttribute('y1', y);
            const label = pointLabel(index);
            const value = numberFormat.format(points[index][1]);
            if (tooltipValue.textContent !== value) tooltipValue.textContent = value;
            if (tooltipLabel.textContent !== label) tooltipLabel.textContent = label;
            const halfWidth = tooltip.offsetWidth / 2 + 6;
            const width = plot.clientWidth;
            tooltip.style.left = `${Math.max(halfWidth, Math.min(width - halfWidth, width * x / plotWidth))}px`;
            tooltip.style.top = `${100 * y / plotHeight}%`;
        }

        function draw() {
            const position = playbackPosition ?? 1;
            const lastSample = Math.floor(position * samples);
            const path = curve.slice(0, lastSample + 1).map((y, index) => (
                `${(inset + span * index / samples).toFixed(2)} ${y.toFixed(2)}`
            ));
            if (position * samples > lastSample) {
                path.push(`${(inset + span * position).toFixed(2)} ${curveY(position).toFixed(2)}`);
            }
            const segment = `M${path.join('L')}`;
            line.setAttribute('d', segment);
            area.setAttribute('d', `${segment}V224H${inset}Z`);
            updateMarker();
        }

        function showSummary(index, quote) {
            const value = quote?.price ?? points[index]?.[1];
            const display = Number.isFinite(value) ? numberFormat.format(value) : '—';
            if (headline.textContent !== display) headline.textContent = display;
            if (marketDate) {
                const date = quote ? formatTehranTime.format(quote.timestamp * 1000) : index >= 0 ? pointLabel(index) : '';
                const caption = date ? ` · ${date}` : '';
                if (marketDate.textContent !== caption) marketDate.textContent = caption;
            }
        }

        function setInputPoint(index) {
            input.value = index;
            input.setAttribute('aria-valuetext', `${pointLabel(index)}، ${numberFormat.format(points[index][1])}`);
        }

        function showPoint(index) {
            card.classList.add('is-interacted');
            stopPlayback();
            active = index;
            setInputPoint(index);
            updateMarker();
        }

        function hidePoint() {
            if (playbackPosition !== null) return;
            active = null;
            if (!points.length) return;
            setInputPoint(points.length - 1);
            updateMarker();
        }

        function emitSpray() {
            if (motion.matches) return;
            const x = dot.getAttribute('cx');
            const y = dot.getAttribute('cy');
            for (let index = 0; index < 6; index++) {
                const particle = document.createElementNS(dot.namespaceURI, 'circle');
                particle.setAttribute('cx', x);
                particle.setAttribute('cy', y);
                particle.setAttribute('r', 1 + Math.random() * 1.5);
                spray.append(particle);
                const drift = -8 - Math.random() * 27;
                const rise = (Math.random() * 9 + 5) * (index % 2 ? 1 : -1);
                const flight = particle.animate([
                    { transform: 'translate(0, 0)', opacity: .8 },
                    { transform: `translate(${drift}px, ${rise}px)`, opacity: 0 },
                ], { duration: 330 + Math.random() * 290, easing: 'ease-out', fill: 'both' });
                flight.onfinish = () => particle.remove();
            }
        }

        function stopPlayback(completed = false) {
            if (!completed) spray.replaceChildren();
            if (playbackPosition === null) return;
            cancelAnimationFrame(frame);
            playbackPosition = null;
            active = null;
            setInputPoint(points.length - 1);
            showSummary(points.length - 1);
            draw();
        }

        function playSeries(playback) {
            cancelAnimationFrame(frame);
            spray.replaceChildren();
            card.classList.add('is-interacted');
            const last = points.length - 1;
            const showObservations = playback === 'observations';
            const duration = showObservations ? last * marketPointDuration : chartRevealDuration;
            let elapsed = 0;
            let previousFrame = performance.now();
            let lastSpray = previousFrame;
            playbackPosition = 0;
            if (showObservations) {
                active = 0;
                setInputPoint(0);
                showSummary(0);
            } else {
                active = null;
            }
            draw();
            emitSpray();

            function tick(now) {
                // Do not skip observations if the browser throttles a background tab.
                elapsed += Math.min(100, Math.max(0, now - previousFrame));
                previousFrame = now;
                const progress = elapsed / duration;
                if (progress >= 1) {
                    stopPlayback(true);
                    emitSpray();
                    return;
                }
                playbackPosition = progress;
                if (showObservations) {
                    const index = Math.floor(progress * last);
                    if (index !== active) {
                        active = index;
                        setInputPoint(index);
                        showSummary(index);
                    }
                }
                draw();
                if (now - lastSpray >= 44) {
                    lastSpray = now;
                    emitSpray();
                }
                frame = requestAnimationFrame(tick);
            }
            frame = requestAnimationFrame(tick);
        }

        function setSeries(next, formatter, key = null, playback = null, quote = null) {
            if (key === marketSeriesKey && (next === points || (key !== null && next.length === points.length
                && next.every(([date, value], index) => date === points[index][0] && value === points[index][1])))) {
                if (marketDate) showSummary(points.length - 1, quote);
                return;
            }
            marketSeriesKey = key;
            cancelAnimationFrame(frame);
            spray.replaceChildren();
            playbackPosition = null;
            points = next;
            numberFormat = formatter;
            active = null;
            tooltip.hidden = true;
            guide.setAttribute('visibility', 'hidden');
            input.disabled = points.length < 2;
            showSummary(points.length - 1, quote);
            if (input.disabled) {
                curve = [];
                line.removeAttribute('d');
                area.removeAttribute('d');
                dot.setAttribute('visibility', 'hidden');
                return;
            }

            input.max = points.length - 1;
            setInputPoint(points.length - 1);
            const target = sampleCurve(points.map(([, value]) => value));
            if (front && !curve.length) playback = 'reveal';
            if (marketDate || playback) {
                curve = target;
                if (!playback || motion.matches) draw();
                else playSeries(playback);
                return;
            }
            const startCurve = curve;
            if (motion.matches || !startCurve.length) {
                curve = target;
                draw();
                return;
            }

            card.classList.add('is-interacted');
            const start = performance.now();
            function tick(now) {
                const progress = Math.min(1, Math.max(0, (now - start) / 550));
                const eased = 1 - (1 - progress) ** 3;
                curve = target.map((y, index) => startCurve[index] + (y - startCurve[index]) * eased);
                draw();
                if (progress < 1) frame = requestAnimationFrame(tick);
            }
            frame = requestAnimationFrame(tick);
        }

        function pointFromPointer(event) {
            if (input.disabled) return;
            const bounds = plot.getBoundingClientRect();
            const x = (event.clientX - bounds.left) * plotWidth / bounds.width;
            const ratio = Math.max(0, Math.min(1, (x - inset) / span));
            showPoint(Math.round(ratio * (points.length - 1)));
        }

        plot.addEventListener('pointermove', (event) => {
            if (event.pointerType !== 'touch') pointFromPointer(event);
        });
        plot.addEventListener('pointerup', pointFromPointer);
        plot.addEventListener('pointerleave', (event) => {
            if (event.pointerType !== 'touch' && document.activeElement !== input) hidePoint();
        });
        plot.addEventListener('pointercancel', hidePoint);
        input.addEventListener('focus', () => showPoint(Number(input.value)));
        input.addEventListener('input', () => showPoint(Number(input.value)));
        input.addEventListener('blur', hidePoint);
        card.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && (active !== null || playbackPosition !== null)) {
                stopPlayback();
                hidePoint();
            }
        });
        motion.addEventListener('change', () => {
            if (motion.matches) stopPlayback();
        });

        if (historical) setSeries(goldHistory, format);
        else if (card.dataset.bitcoinUrl) connectBitcoinHistory(card, setSeries);
        else connectMarketHistory(card, setSeries);

        const observer = new IntersectionObserver(([entry]) => {
            if (!entry.isIntersecting) return;
            observer.disconnect();
            card.classList.add('is-revealed');
        }, { threshold: .2 });
        observer.observe(card);

        return (isFront) => {
            front = isFront;
            if (!front) stopPlayback();
            else if (curve.length && !motion.matches) playSeries('reveal');
        };
    }

    const heroEffects = document.querySelector('.home .ex-hero > .earnix-hero-effects');
    if (heroEffects && 'IntersectionObserver' in window) {
        let heroVisible = false;
        const syncHeroEffects = () => heroEffects.classList.toggle('is-in-view', heroVisible && !document.hidden);
        new IntersectionObserver(([entry]) => {
            heroVisible = entry.isIntersecting;
            syncHeroEffects();
        }).observe(heroEffects.parentElement);
        document.addEventListener('visibilitychange', syncHeroEffects);
    }

    const cardLightMedia = window.matchMedia('(min-width: 1001px) and (hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference)');
    if ('IntersectionObserver' in window && window.CSS?.supports('mask-composite', 'exclude')) {
        const cards = document.querySelectorAll([
            ':is(#home-directory-featured, #home-directory-exchange, #home-directory-prop) > .home-directory-cards > .home-profile',
            '.home .elementor-46 > :is([data-id="2b683b58"], [data-id="46615153"]) .ex-grid > a.ex-tile',
        ].join(','));
        const lights = new Map();
        const visibleCards = new Set();
        const syncCardLights = () => {
            cards.forEach((card, index) => {
                const active = cardLightMedia.matches && !document.hidden && visibleCards.has(card);
                if (active && !lights.has(card)) {
                    const light = document.createElement('span');
                    light.className = 'home-card-light';
                    light.setAttribute('aria-hidden', 'true');
                    light.style.setProperty('--home-card-light-delay', `${-(index % 4) * 1.5}s`);
                    card.classList.add('home-card-light-host');
                    card.append(light);
                    lights.set(card, light);
                }
                lights.get(card)?.toggleAttribute('data-card-light-active', active);
            });
        };
        const observer = new IntersectionObserver(entries => {
            for (const entry of entries) {
                if (entry.intersectionRatio >= .4) visibleCards.add(entry.target);
                else visibleCards.delete(entry.target);
            }
            syncCardLights();
        }, { threshold: .4 });
        cards.forEach(card => observer.observe(card));
        cardLightMedia.addEventListener('change', syncCardLights);
        document.addEventListener('visibilitychange', syncCardLights);
    }

    let heroNavigationPending = false;
    const heroButtons = '.ex-hero :is([data-id="74d8c90a"], .earnix-hero-planning, [data-id="6bb68339"]) > a.elementor-button';
    document.querySelectorAll(heroButtons).forEach(button => {
        button.addEventListener('click', event => {
            if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey
                || event.shiftKey || event.altKey || motion.matches
                || (button.target && button.target.toLowerCase() !== '_self') || button.hasAttribute('download')) return;

            event.preventDefault();
            if (heroNavigationPending) return;
            heroNavigationPending = true;
            const bounds = button.getBoundingClientRect();
            const x = event.detail ? event.clientX - bounds.left - button.clientLeft : button.clientWidth / 2;
            const y = event.detail ? event.clientY - bounds.top - button.clientTop : button.clientHeight / 2;
            const spray = document.createElement('span');
            spray.className = 'earnix-hero-click-spray';
            spray.setAttribute('aria-hidden', 'true');
            spray.style.setProperty('--spray-x', `${x}px`);
            spray.style.setProperty('--spray-y', `${y}px`);
            button.append(spray);

            const destination = button.href;
            setTimeout(() => {
                spray.remove();
                heroNavigationPending = false;
                window.location.assign(destination);
            }, 200);
        });
    });

    const pair = document.querySelector('[data-id="9e9965"] .earnix-peak-pair');
    if (pair) {
        // Add the decoration even when Elementor serves a cached card template.
        pair.querySelectorAll(':scope > [data-earnix-peak]').forEach(card => {
            if (card.querySelector('.earnix-peak__rim-light')) return;
            const light = document.createElement('span');
            light.className = 'earnix-peak__rim-light';
            light.setAttribute('aria-hidden', 'true');
            card.prepend(light);
        });
        let started = false;
        const start = () => {
            if (started) return;
            started = true;
            observer.disconnect();
            pair.removeEventListener('focusin', start);
            pair.removeEventListener('pointerdown', start);
            const setChartFront = new Map();
            pair.querySelectorAll('[data-earnix-peak]').forEach((card) => {
                connectCardSpray(card);
                const setFront = initialize(card);
                if (card.dataset.earnixPeak !== 'market') setChartFront.set(card.dataset.earnixPeak, setFront);
            });
            connectGoldQuote(pair.querySelector('[data-quote-url]'));
            initializeDeck(pair, setChartFront);
        };
        // On mobile the deck can sit below the hero. Fetch quotes as it comes into view.
        const observer = new IntersectionObserver(([entry]) => {
            if (entry.isIntersecting) start();
        }, { rootMargin: '160px 0px' });
        observer.observe(pair);
        pair.addEventListener('focusin', start);
        pair.addEventListener('pointerdown', start);
    }
})();
