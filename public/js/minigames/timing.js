(() => {
    window.MiniGames = window.MiniGames || {};

    const REQUIRED_HITS = 5;
    const ZONE_WIDTHS = [32, 26, 21, 17, 13];
    const CURSOR_SPEED_PER_SEC = 75; // постоянная скорость: 75% трека в секунду
    const HIT_TOLERANCE_PERCENT = 2.0; // небольшой допуск по краям зоны
    const PAUSE_AFTER_ACTION_MS = 350;

    window.MiniGames.timing = {
        title: 'Скилл-тест: тайминг-бар',

        mount(container, { onWin, onFail, onProgress }) {
            let hits = 0;
            let pos = 0; // позиция левого края ползунка в %
            let dir = 1;
            let zoneStart = 34;
            let zoneWidth = ZONE_WIDTHS[0];
            let lastTime = 0;
            let rafId = null;
            let pauseTimer = null;
            let running = true;
            let locked = false;
            let destroyed = false;

            const desc = document.createElement('p');
            desc.style.fontSize = '14px';
            desc.textContent = `Остановите ползунок в зелёной зоне ${REQUIRED_HITS} раз подряд (кнопка или Пробел).`;

            const badge = document.createElement('div');
            badge.className = 'stat-pill';
            badge.style.display = 'inline-block';
            badge.textContent = `Попаданий: 0 / ${REQUIRED_HITS}`;

            const track = document.createElement('div');
            track.className = 'game-track';

            const zoneEl = document.createElement('div');
            zoneEl.className = 'game-zone';
            zoneEl.style.transition = 'none';

            const cursorEl = document.createElement('div');
            cursorEl.className = 'game-cursor';
            cursorEl.style.transition = 'none';

            track.append(zoneEl, cursorEl);

            const stopBtn = document.createElement('button');
            stopBtn.type = 'button';
            stopBtn.className = 'btn btn-success';
            stopBtn.textContent = 'Стоп!';

            container.append(desc, badge, track, stopBtn);

            const getCursorWidthPercent = () => {
                const trackW = track.clientWidth || 1;
                const cursorW = cursorEl.offsetWidth || 8;
                return (cursorW / trackW) * 100;
            };

            const placeZone = () => {
                zoneWidth = ZONE_WIDTHS[Math.min(hits, ZONE_WIDTHS.length - 1)];
                const minStart = 6;
                const maxStart = 94 - zoneWidth;
                zoneStart = minStart + Math.random() * Math.max(1, maxStart - minStart);
                zoneEl.style.left = `${zoneStart}%`;
                zoneEl.style.width = `${zoneWidth}%`;
                zoneEl.style.background = '#00b956';
            };

            const tick = (now) => {
                if (!running || destroyed) return;
                const dt = lastTime ? Math.min(0.05, (now - lastTime) / 1000) : 0;
                lastTime = now;

                if (!locked) {
                    const cursorWidthPct = getCursorWidthPercent();
                    const maxPos = Math.max(0, 100 - cursorWidthPct);
                    pos += dir * CURSOR_SPEED_PER_SEC * dt;
                    if (pos >= maxPos) {
                        pos = maxPos;
                        dir = -1;
                    } else if (pos <= 0) {
                        pos = 0;
                        dir = 1;
                    }
                    cursorEl.style.left = `${pos}%`;
                }

                rafId = requestAnimationFrame(tick);
            };

            const scheduleNext = (afterReset) => {
                pauseTimer = setTimeout(() => {
                    pauseTimer = null;
                    if (destroyed || !running) return;
                    if (afterReset) {
                        pos = 0;
                        dir = 1;
                        cursorEl.style.left = '0%';
                    }
                    placeZone();
                    locked = false;
                    stopBtn.disabled = false;
                    lastTime = performance.now();
                }, PAUSE_AFTER_ACTION_MS);
            };

            const handleStop = () => {
                if (!running || locked || destroyed || stopBtn.disabled) return;

                locked = true;
                stopBtn.disabled = true;

                const cursorWidthPct = getCursorWidthPercent();
                const cursorCenter = pos + cursorWidthPct / 2;
                const isHit =
                    cursorCenter >= zoneStart - HIT_TOLERANCE_PERCENT &&
                    cursorCenter <= zoneStart + zoneWidth + HIT_TOLERANCE_PERCENT;

                if (isHit) {
                    hits++;
                    badge.textContent = `Попаданий: ${hits} / ${REQUIRED_HITS}`;
                    zoneEl.style.background = '#16a34a';

                    if (hits >= REQUIRED_HITS) {
                        running = false;
                        onWin();
                    } else {
                        onProgress(`Точно! Зона сужается (${hits}/${REQUIRED_HITS})`, '#007a37');
                        scheduleNext(false);
                    }
                } else {
                    hits = 0;
                    badge.textContent = `Попаданий: 0 / ${REQUIRED_HITS}`;
                    zoneEl.style.background = '#dc2626';
                    onFail('Мимо! Серия сброшена, попробуй снова.');
                    scheduleNext(true);
                }
            };

            const onKeyDown = (e) => {
                if (e.code === 'Space') {
                    e.preventDefault();
                    handleStop();
                }
            };

            stopBtn.addEventListener('click', handleStop);
            document.addEventListener('keydown', onKeyDown);

            placeZone();
            stopBtn.focus();
            rafId = requestAnimationFrame(tick);

            return {
                destroy() {
                    destroyed = true;
                    running = false;
                    if (rafId !== null) {
                        cancelAnimationFrame(rafId);
                        rafId = null;
                    }
                    if (pauseTimer !== null) {
                        clearTimeout(pauseTimer);
                        pauseTimer = null;
                    }
                    stopBtn.removeEventListener('click', handleStop);
                    document.removeEventListener('keydown', onKeyDown);
                },
            };
        },
    };
})();