(() => {
    window.MiniGames = window.MiniGames || {};

    const GRID_COLS = 3;
    const GRID_ROWS = 3;
    const TOTAL_CUPS = GRID_COLS * GRID_ROWS; // 9 наперстков
    const TOTAL_ROUNDS = 3;

    // Параметры сложности по раундам: кол-во шариков, число обменов, длительность одного обмена (сек)
    const ROUNDS_CONFIG = [
        { balls: 1, swaps: 6, swapDuration: 0.48 },
        { balls: 2, swaps: 8, swapDuration: 0.42 },
        { balls: 3, swaps: 10, swapDuration: 0.36 },
    ];

    const easeInOutCubic = (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);

    window.MiniGames.thimbles = {
        title: 'Скилл-тест: наперстки',

        mount(container, { onWin, onFail, onProgress }) {
            let roundIndex = 0;
            let phase = 'idle'; // 'reveal' | 'hide' | 'shuffle' | 'pick' | 'result'
            let rafId = null;
            let timers = [];
            let destroyed = false;

            // Массив состояний 9 наперстков
            // slot — текущий индекс ячейки (0..8), hasBall — спрятан ли шарик, picked — уже открыт игроком
            const cups = [];
            let foundBalls = 0;

            // Состояние текущей анимации обмена двух наперстков
            let activeSwap = null;
            let remainingSwaps = 0;
            let lastTime = 0;

            const desc = document.createElement('p');
            desc.style.fontSize = '14px';
            desc.style.margin = '0 0 10px';
            desc.textContent = 'Запомните, где спрятаны шарики, проследите за перемешиванием и откройте все.';

            const badge = document.createElement('div');
            badge.className = 'stat-pill';
            badge.style.display = 'inline-block';
            badge.style.marginBottom = '14px';

            const board = document.createElement('div');
            board.className = 'thimbles-board';

            container.append(desc, badge, board);

            const schedule = (fn, ms) => {
                const id = setTimeout(() => {
                    timers = timers.filter((t) => t !== id);
                    if (!destroyed) fn();
                }, ms);
                timers.push(id);
                return id;
            };

            const getSlotCoords = (slotIndex) => {
                const col = slotIndex % GRID_COLS;
                const row = Math.floor(slotIndex / GRID_COLS);
                const cellW = board.clientWidth / GRID_COLS;
                const cellH = board.clientHeight / GRID_ROWS;
                return {
                    x: col * cellW + cellW / 2,
                    y: row * cellH + cellH / 2,
                };
            };

            const setCupTransform = (cup, x, y, liftY = 0) => {
                cup.el.style.transform = `translate(${x - cup.width / 2}px, ${y - cup.height / 2}px)`;
                cup.capEl.style.transform = `translateY(${liftY}px)`;
            };

            const syncAllCupsToSlots = (liftBalls = false, liftAllPicked = false) => {
                cups.forEach((cup) => {
                    const { x, y } = getSlotCoords(cup.slot);
                    const shouldLift = (liftBalls && cup.hasBall) || (liftAllPicked && cup.picked);
                    setCupTransform(cup, x, y, shouldLift ? -26 : 0);
                    cup.ballEl.style.opacity = shouldLift && cup.hasBall ? '1' : '0';
                });
            };

            const updateBadge = () => {
                const cfg = ROUNDS_CONFIG[roundIndex];
                if (phase === 'pick') {
                    badge.textContent = `Раунд ${roundIndex + 1}/${TOTAL_ROUNDS} • Найдено: ${foundBalls}/${cfg.balls}`;
                } else {
                    badge.textContent = `Раунд ${roundIndex + 1}/${TOTAL_ROUNDS} • Шариков: ${cfg.balls}`;
                }
            };

            // Создаём 9 DOM-элементов наперстков
            for (let i = 0; i < TOTAL_CUPS; i++) {
                const el = document.createElement('button');
                el.type = 'button';
                el.className = 'thimble-item';
                el.setAttribute('aria-label', `Наперсток ${i + 1}`);

                const ballEl = document.createElement('span');
                ballEl.className = 'thimble-ball';

                const capEl = document.createElement('span');
                capEl.className = 'thimble-cap';

                el.append(ballEl, capEl);
                board.appendChild(el);

                const cup = {
                    id: i,
                    slot: i,
                    hasBall: false,
                    picked: false,
                    el,
                    ballEl,
                    capEl,
                    width: 64,
                    height: 64,
                    onClick: () => handlePick(cup),
                };

                el.addEventListener('click', cup.onClick);
                cups.push(cup);
            }

            const startNextSwap = () => {
                if (remainingSwaps <= 0) {
                    activeSwap = null;
                    phase = 'pick';
                    board.classList.add('is-picking');
                    updateBadge();
                    onProgress(`Выбирайте наперстки с шариками (нужно: ${ROUNDS_CONFIG[roundIndex].balls})`, '#374151');
                    return;
                }

                // Выбираем два разных наперстка
                const idxA = Math.floor(Math.random() * TOTAL_CUPS);
                let idxB = Math.floor(Math.random() * (TOTAL_CUPS - 1));
                if (idxB >= idxA) idxB++;

                const cupA = cups[idxA];
                const cupB = cups[idxB];
                const fromA = getSlotCoords(cupA.slot);
                const fromB = getSlotCoords(cupB.slot);

                // Меняем целевые слоты местами
                const tempSlot = cupA.slot;
                cupA.slot = cupB.slot;
                cupB.slot = tempSlot;

                activeSwap = {
                    cupA,
                    cupB,
                    fromA,
                    fromB,
                    toA: getSlotCoords(cupA.slot),
                    toB: getSlotCoords(cupB.slot),
                    elapsed: 0,
                    duration: ROUNDS_CONFIG[roundIndex].swapDuration,
                };
                remainingSwaps--;
            };

            const tick = (now) => {
                if (destroyed) return;
                const dt = lastTime ? Math.min(0.05, (now - lastTime) / 1000) : 0;
                lastTime = now;

                if (phase === 'shuffle' && activeSwap) {
                    activeSwap.elapsed += dt;
                    const rawT = Math.min(1, activeSwap.elapsed / activeSwap.duration);
                    const t = easeInOutCubic(rawT);

                    // Небольшая дуга по Y/X, чтобы наперстки визуально «обходили» друг друга
                    const arc = Math.sin(rawT * Math.PI) * 14;
                    const ax = activeSwap.fromA.x + (activeSwap.toA.x - activeSwap.fromA.x) * t;
                    const ay = activeSwap.fromA.y + (activeSwap.toA.y - activeSwap.fromA.y) * t - arc;
                    const bx = activeSwap.fromB.x + (activeSwap.toB.x - activeSwap.fromB.x) * t;
                    const by = activeSwap.fromB.y + (activeSwap.toB.y - activeSwap.fromB.y) * t + arc;

                    activeSwap.cupA.el.style.zIndex = '5';
                    activeSwap.cupB.el.style.zIndex = '4';
                    setCupTransform(activeSwap.cupA, ax, ay, 0);
                    setCupTransform(activeSwap.cupB, bx, by, 0);

                    if (rawT >= 1) {
                        activeSwap.cupA.el.style.zIndex = '';
                        activeSwap.cupB.el.style.zIndex = '';
                        setCupTransform(activeSwap.cupA, activeSwap.toA.x, activeSwap.toA.y, 0);
                        setCupTransform(activeSwap.cupB, activeSwap.toB.x, activeSwap.toB.y, 0);
                        startNextSwap();
                    }
                }

                rafId = requestAnimationFrame(tick);
            };

            const startRound = () => {
                const cfg = ROUNDS_CONFIG[roundIndex];
                phase = 'reveal';
                foundBalls = 0;
                activeSwap = null;
                board.classList.remove('is-picking');

                // Сбрасываем наперстки и случайно распределяем шарики
                cups.forEach((cup, i) => {
                    cup.slot = i;
                    cup.hasBall = false;
                    cup.picked = false;
                    cup.capEl.classList.remove('is-wrong', 'is-right');
                });

                const pool = Array.from({ length: TOTAL_CUPS }, (_, i) => i);
                for (let b = 0; b < cfg.balls; b++) {
                    const pickIdx = Math.floor(Math.random() * pool.length);
                    const cupIdx = pool.splice(pickIdx, 1)[0];
                    cups[cupIdx].hasBall = true;
                }

                updateBadge();
                syncAllCupsToSlots(true, false);
                onProgress('Запомните, где шарики...', '#374151');

                // Через 1.15 сек опускаем наперстки
                schedule(() => {
                    phase = 'hide';
                    syncAllCupsToSlots(false, false);

                    // Через 0.45 сек начинаем перемешивание
                    schedule(() => {
                        phase = 'shuffle';
                        remainingSwaps = cfg.swaps;
                        onProgress('Следите за наперстками!', '#2563eb');
                        startNextSwap();
                    }, 450);
                }, 1150);
            };

            const handlePick = (cup) => {
                if (phase !== 'pick' || cup.picked || destroyed) return;

                cup.picked = true;
                const { x, y } = getSlotCoords(cup.slot);
                setCupTransform(cup, x, y, -26);

                if (cup.hasBall) {
                    foundBalls++;
                    cup.ballEl.style.opacity = '1';
                    cup.capEl.classList.add('is-right');
                    updateBadge();

                    const cfg = ROUNDS_CONFIG[roundIndex];
                    if (foundBalls >= cfg.balls) {
                        phase = 'result';
                        board.classList.remove('is-picking');

                        if (roundIndex + 1 >= TOTAL_ROUNDS) {
                            onWin();
                        } else {
                            onProgress(`Раунд ${roundIndex + 1} пройден! Дальше +1 шарик.`, '#007a37');
                            roundIndex++;
                            schedule(startRound, 950);
                        }
                    } else {
                        onProgress(`Есть! Осталось найти: ${cfg.balls - foundBalls}`, '#007a37');
                    }
                } else {
                    phase = 'result';
                    board.classList.remove('is-picking');
                    cup.capEl.classList.add('is-wrong');
                    // Показываем, где на самом деле были все шарики
                    syncAllCupsToSlots(true, true);
                    onFail('Пусто! Пробуем этот раунд заново.');
                    schedule(startRound, 1300);
                }
            };

            // Измеряем размеры и запускаем первый раунд
            const onResize = () => {
                if (phase !== 'shuffle') {
                    syncAllCupsToSlots(phase === 'reveal' || phase === 'result', phase === 'pick' || phase === 'result');
                }
            };

            window.addEventListener('resize', onResize);
            startRound();
            lastTime = performance.now();
            rafId = requestAnimationFrame(tick);

            return {
                destroy() {
                    destroyed = true;
                    phase = 'idle';
                    if (rafId !== null) {
                        cancelAnimationFrame(rafId);
                        rafId = null;
                    }
                    timers.forEach((id) => clearTimeout(id));
                    timers = [];
                    window.removeEventListener('resize', onResize);
                    cups.forEach((cup) => cup.el.removeEventListener('click', cup.onClick));
                },
            };
        },
    };
})();