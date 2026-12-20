(() => {
    window.MiniGames = window.MiniGames || {};

    const SEQUENCE_LENGTH = 6;
    const STEP_ON_SEC = 0.52;   // длительность подсветки кнопки при показе
    const STEP_OFF_SEC = 0.22;  // пауза между шагами
    const PLAYER_FLASH_SEC = 0.22;
    const START_DELAY_SEC = 0.55;
    const RETRY_DELAY_SEC = 1.05;

    const PAD_CONFIG = [
        { id: 0, label: '1', className: 'seq-pad-red' },
        { id: 1, label: '2', className: 'seq-pad-green' },
        { id: 2, label: '3', className: 'seq-pad-blue' },
        { id: 3, label: '4', className: 'seq-pad-yellow' },
    ];

    window.MiniGames.sequence = {
        title: 'Скилл-тест: повтори последовательность',

        mount(container, { onWin, onFail, onProgress }) {
            let phase = 'delay_start'; // 'delay_start' | 'show_on' | 'show_off' | 'input' | 'delay_retry' | 'done'
            let sequence = [];
            let showIndex = 0;
            let inputIndex = 0;
            let phaseTimer = 0;
            let activePadId = -1;
            let playerFlashTimer = 0;
            let playerFlashPadId = -1;

            let rafId = null;
            let lastTime = 0;
            let destroyed = false;

            const desc = document.createElement('p');
            desc.style.fontSize = '14px';
            desc.style.margin = '0 0 10px';
            desc.textContent = `Запомните порядок подсветки и нажмите 4 кнопки в той же последовательности (${SEQUENCE_LENGTH} шагов).`;

            const badge = document.createElement('div');
            badge.className = 'stat-pill';
            badge.style.display = 'inline-block';
            badge.style.marginBottom = '14px';
            badge.textContent = `Шаг: 0 / ${SEQUENCE_LENGTH}`;

            const grid = document.createElement('div');
            grid.className = 'sequence-grid';

            const pads = [];

            container.append(desc, badge, grid);

            const setActivePad = (padId) => {
                if (activePadId === padId) return;
                activePadId = padId;
                pads.forEach((pad, idx) => {
                    pad.el.classList.toggle('is-active', idx === padId);
                });
            };

            const setInputEnabled = (enabled) => {
                grid.classList.toggle('is-input', enabled);
                pads.forEach((pad) => {
                    pad.el.disabled = !enabled;
                });
            };

            const updateBadge = () => {
                badge.textContent = `Шаг: ${inputIndex} / ${SEQUENCE_LENGTH}`;
            };

            const generateSequence = () => {
                sequence = [];
                for (let i = 0; i < SEQUENCE_LENGTH; i++) {
                    sequence.push(Math.floor(Math.random() * PAD_CONFIG.length));
                }
            };

            const startNewAttempt = () => {
                generateSequence();
                showIndex = 0;
                inputIndex = 0;
                phase = 'delay_start';
                phaseTimer = START_DELAY_SEC;
                setActivePad(-1);
                setInputEnabled(false);
                updateBadge();
                onProgress('Смотрите внимательно...', '#374151');
            };

            const handlePadClick = (padId) => {
                if (phase !== 'input' || destroyed) return;

                playerFlashPadId = padId;
                playerFlashTimer = PLAYER_FLASH_SEC;
                setActivePad(padId);

                if (sequence[inputIndex] === padId) {
                    inputIndex++;
                    updateBadge();

                    if (inputIndex >= SEQUENCE_LENGTH) {
                        phase = 'done';
                        setInputEnabled(false);
                        onWin();
                    } else {
                        onProgress(`Верно! Осталось шагов: ${SEQUENCE_LENGTH - inputIndex}`, '#007a37');
                    }
                } else {
                    phase = 'delay_retry';
                    phaseTimer = RETRY_DELAY_SEC;
                    setInputEnabled(false);
                    pads[padId].el.classList.add('is-wrong');
                    onFail('Ошибка! Показываю новую последовательность...');
                }
            };

            PAD_CONFIG.forEach((cfg) => {
                const el = document.createElement('button');
                el.type = 'button';
                el.className = `seq-pad ${cfg.className}`;
                el.textContent = cfg.label;
                el.setAttribute('aria-label', `Кнопка ${cfg.label}`);

                const onClick = () => handlePadClick(cfg.id);
                el.addEventListener('click', onClick);
                grid.appendChild(el);

                pads.push({ id: cfg.id, el, onClick });
            });

            const tick = (now) => {
                if (destroyed) return;
                const dt = lastTime ? Math.min(0.05, (now - lastTime) / 1000) : 0;
                lastTime = now;

                if (playerFlashTimer > 0) {
                    playerFlashTimer -= dt;
                    if (playerFlashTimer <= 0 && phase === 'input') {
                        playerFlashPadId = -1;
                        setActivePad(-1);
                    }
                }

                if (phase === 'delay_start') {
                    phaseTimer -= dt;
                    if (phaseTimer <= 0) {
                        phase = 'show_on';
                        phaseTimer = STEP_ON_SEC;
                        setActivePad(sequence[showIndex]);
                    }
                } else if (phase === 'show_on') {
                    phaseTimer -= dt;
                    if (phaseTimer <= 0) {
                        setActivePad(-1);
                        phase = 'show_off';
                        phaseTimer = STEP_OFF_SEC;
                    }
                } else if (phase === 'show_off') {
                    phaseTimer -= dt;
                    if (phaseTimer <= 0) {
                        showIndex++;
                        if (showIndex >= SEQUENCE_LENGTH) {
                            phase = 'input';
                            setInputEnabled(true);
                            onProgress('Ваш ход! Повторите последовательность.', '#2563eb');
                        } else {
                            phase = 'show_on';
                            phaseTimer = STEP_ON_SEC;
                            setActivePad(sequence[showIndex]);
                        }
                    }
                } else if (phase === 'delay_retry') {
                    phaseTimer -= dt;
                    if (phaseTimer <= 0) {
                        pads.forEach((pad) => pad.el.classList.remove('is-wrong'));
                        startNewAttempt();
                    }
                }

                rafId = requestAnimationFrame(tick);
            };

            startNewAttempt();
            lastTime = performance.now();
            rafId = requestAnimationFrame(tick);

            return {
                destroy() {
                    destroyed = true;
                    phase = 'done';
                    if (rafId !== null) {
                        cancelAnimationFrame(rafId);
                        rafId = null;
                    }
                    pads.forEach((pad) => pad.el.removeEventListener('click', pad.onClick));
                },
            };
        },
    };
})();