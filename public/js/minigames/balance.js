(() => {
    window.MiniGames = window.MiniGames || {};

    const REQUIRED_HOLD_SEC = 5.0;
    const ZONE_HEIGHT_PERCENT = 28;
    const CURSOR_HEIGHT_PERCENT = 4;
    const GRAVITY_PERCENT_PER_SEC2 = 115; // сила тяги вниз
    const CLICK_IMPULSE_PERCENT_PER_SEC = 46; // подъём от одного клика / пробела
    const MAX_UP_SPEED = 55;
    const MAX_DOWN_SPEED = -65;
    const DRAIN_RATE = 0.55; // скорость потери прогресса, если ползунок вне зоны

    window.MiniGames.balance = {
        title: 'Скилл-тест: удержание баланса',

        mount(container, { onWin, onProgress }) {
            let cursorY = 45; // % от нижнего края шкалы (0..100 - CURSOR_HEIGHT_PERCENT)
            let velocity = 0;
            let zonePhase = Math.random() * Math.PI * 2;
            let zoneY = 36; // нижний край зелёной зоны в %
            let holdTime = 0;
            let running = true;
            let destroyed = false;
            let lastTime = 0;
            let rafId = null;

            const desc = document.createElement('p');
            desc.style.fontSize = '14px';
            desc.style.margin = '0 0 10px';
            desc.textContent = `Кликайте или жмите Пробел, чтобы удерживать ползунок в зелёной зоне ${REQUIRED_HOLD_SEC.toFixed(0)} сек.`;

            const badge = document.createElement('div');
            badge.className = 'stat-pill';
            badge.style.display = 'inline-block';
            badge.style.marginBottom = '12px';
            badge.textContent = `Удержание: 0.0 / ${REQUIRED_HOLD_SEC.toFixed(1)} сек`;

            const wrap = document.createElement('div');
            wrap.className = 'balance-wrap';

            const track = document.createElement('div');
            track.className = 'balance-track';

            const zoneEl = document.createElement('div');
            zoneEl.className = 'balance-zone';
            zoneEl.style.height = `${ZONE_HEIGHT_PERCENT}%`;

            const cursorEl = document.createElement('div');
            cursorEl.className = 'balance-cursor';
            cursorEl.style.height = `${CURSOR_HEIGHT_PERCENT}%`;

            track.append(zoneEl, cursorEl);

            const progressWrap = document.createElement('div');
            progressWrap.className = 'balance-progress-bar';

            const progressFill = document.createElement('div');
            progressFill.className = 'balance-progress-fill';
            progressWrap.appendChild(progressFill);

            wrap.append(track, progressWrap);

            const pushBtn = document.createElement('button');
            pushBtn.type = 'button';
            pushBtn.className = 'btn btn-primary';
            pushBtn.style.marginTop = '12px';
            pushBtn.textContent = 'Вверх! (Пробел)';

            container.append(desc, badge, wrap, pushBtn);

            const boost = () => {
                if (!running || destroyed) return;
                velocity = Math.min(MAX_UP_SPEED, velocity + CLICK_IMPULSE_PERCENT_PER_SEC);
            };

            const onKeyDown = (e) => {
                if (e.code === 'Space') {
                    e.preventDefault();
                    boost();
                }
            };

            const tick = (now) => {
                if (!running || destroyed) return;
                const dt = lastTime ? Math.min(0.05, (now - lastTime) / 1000) : 0;
                lastTime = now;

                // 1. Плавное движение зелёной зоны вверх-вниз
                zonePhase += dt * 1.15;
                const maxZoneY = 100 - ZONE_HEIGHT_PERCENT;
                zoneY = (Math.sin(zonePhase) * 0.5 + 0.5) * maxZoneY;

                // 2. Физика ползунка: гравитация тянет вниз
                velocity -= GRAVITY_PERCENT_PER_SEC2 * dt;
                velocity = Math.max(MAX_DOWN_SPEED, Math.min(MAX_UP_SPEED, velocity));
                cursorY += velocity * dt;

                const maxCursorY = 100 - CURSOR_HEIGHT_PERCENT;
                if (cursorY <= 0) {
                    cursorY = 0;
                    velocity = 0;
                } else if (cursorY >= maxCursorY) {
                    cursorY = maxCursorY;
                    velocity = 0;
                }

                // 3. Проверяем попадание центра ползунка внутрь зоны
                const cursorCenter = cursorY + CURSOR_HEIGHT_PERCENT / 2;
                const isInside = cursorCenter >= zoneY && cursorCenter <= zoneY + ZONE_HEIGHT_PERCENT;

                if (isInside) {
                    holdTime = Math.min(REQUIRED_HOLD_SEC, holdTime + dt);
                    zoneEl.classList.add('is-active');
                    onProgress('Отлично! Держите в зоне!', '#007a37');
                } else {
                    holdTime = Math.max(0, holdTime - dt * DRAIN_RATE);
                    zoneEl.classList.remove('is-active');
                    onProgress('Ползунок вне зоны — подбрасывайте!', '#b45309');
                }

                // 4. Обновляем UI
                zoneEl.style.bottom = `${zoneY}%`;
                cursorEl.style.bottom = `${cursorY}%`;
                const pct = (holdTime / REQUIRED_HOLD_SEC) * 100;
                progressFill.style.width = `${pct}%`;
                badge.textContent = `Удержание: ${holdTime.toFixed(1)} / ${REQUIRED_HOLD_SEC.toFixed(1)} сек`;

                if (holdTime >= REQUIRED_HOLD_SEC) {
                    running = false;
                    pushBtn.disabled = true;
                    onWin();
                    return;
                }

                rafId = requestAnimationFrame(tick);
            };

            pushBtn.addEventListener('click', boost);
            document.addEventListener('keydown', onKeyDown);

            pushBtn.focus();
            lastTime = performance.now();
            rafId = requestAnimationFrame(tick);

            return {
                destroy() {
                    destroyed = true;
                    running = false;
                    if (rafId !== null) {
                        cancelAnimationFrame(rafId);
                        rafId = null;
                    }
                    pushBtn.removeEventListener('click', boost);
                    document.removeEventListener('keydown', onKeyDown);
                },
            };
        },
    };
})();