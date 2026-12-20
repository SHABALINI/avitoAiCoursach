(() => {
    window.MiniGames = window.MiniGames || {};

    const WIRE_COLORS = [
        { id: 'red', name: 'Красный', hex: '#ef4444' },
        { id: 'blue', name: 'Синий', hex: '#3b82f6' },
        { id: 'yellow', name: 'Жёлтый', hex: '#eab308' },
        { id: 'green', name: 'Зелёный', hex: '#10b981' },
        { id: 'orange', name: 'Оранжевый', hex: '#f97316' },
        { id: 'purple', name: 'Фиолетовый', hex: '#8b5cf6' },
        { id: 'cyan', name: 'Бирюзовый', hex: '#06b6d4' },
    ];

    const shuffle = (arr) => {
        const copy = arr.slice();
        for (let i = copy.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [copy[i], copy[j]] = [copy[j], copy[i]];
        }
        return copy;
    };

    window.MiniGames.wires = {
        title: 'Скилл-тест: соединение проводов',

        mount(container, { onWin, onFail, onProgress }) {
            const total = WIRE_COLORS.length;
            const leftOrder = shuffle(WIRE_COLORS);
            const rightOrder = shuffle(WIRE_COLORS);

            const connected = new Map(); // colorId -> { leftBtn, rightBtn, pathEl, hex }
            let selectedLeft = null;     // { id, hex, btn }
            let dragging = false;
            let activePath = null;
            let destroyed = false;
            let completed = false;
            let errorTimer = null;

            const desc = document.createElement('p');
            desc.style.fontSize = '14px';
            desc.style.margin = '0 0 10px';
            desc.textContent = 'Соедините все 7 пар проводов одного цвета (перетащите или кликните по очереди).';

            const badge = document.createElement('div');
            badge.className = 'stat-pill';
            badge.style.display = 'inline-block';
            badge.style.marginBottom = '12px';
            badge.textContent = `Соединено: 0 / ${total}`;

            const board = document.createElement('div');
            board.className = 'wires-board';

            const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.setAttribute('class', 'wires-svg');

            const leftCol = document.createElement('div');
            leftCol.className = 'wires-col wires-col-left';

            const rightCol = document.createElement('div');
            rightCol.className = 'wires-col wires-col-right';

            board.append(svg, leftCol, rightCol);
            container.append(desc, badge, board);

            const leftButtons = new Map();
            const rightButtons = new Map();

            const getPinCenter = (btn) => {
                const boardRect = board.getBoundingClientRect();
                const btnRect = btn.getBoundingClientRect();
                return {
                    x: btnRect.left - boardRect.left + btnRect.width / 2,
                    y: btnRect.top - boardRect.top + btnRect.height / 2,
                };
            };

            const buildCurveD = (x1, y1, x2, y2) => {
                const dx = Math.max(40, Math.abs(x2 - x1) * 0.45);
                return `M ${x1} ${y1} C ${x1 + dx} ${y1}, ${x2 - dx} ${y2}, ${x2} ${y2}`;
            };

            const createPath = (hex) => {
                const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                path.setAttribute('fill', 'none');
                path.setAttribute('stroke', hex);
                path.setAttribute('stroke-width', '8');
                path.setAttribute('stroke-linecap', 'round');
                return path;
            };

            const removeActivePath = () => {
                if (activePath && activePath.parentNode) {
                    activePath.parentNode.removeChild(activePath);
                }
                activePath = null;
            };

            const clearSelection = () => {
                if (selectedLeft) {
                    selectedLeft.btn.classList.remove('is-selected');
                }
                selectedLeft = null;
                dragging = false;
                removeActivePath();
            };

            const redrawConnected = () => {
                connected.forEach((entry) => {
                    const p1 = getPinCenter(entry.leftBtn);
                    const p2 = getPinCenter(entry.rightBtn);
                    entry.pathEl.setAttribute('d', buildCurveD(p1.x, p1.y, p2.x, p2.y));
                });
            };

            const tryConnect = (colorId, rightBtn) => {
                if (!selectedLeft || destroyed || completed) return;
                if (connected.has(colorId)) return;

                if (selectedLeft.id === colorId) {
                    const pathEl = createPath(selectedLeft.hex);
                    const p1 = getPinCenter(selectedLeft.btn);
                    const p2 = getPinCenter(rightBtn);
                    pathEl.setAttribute('d', buildCurveD(p1.x, p1.y, p2.x, p2.y));
                    svg.appendChild(pathEl);

                    selectedLeft.btn.classList.remove('is-selected');
                    selectedLeft.btn.classList.add('is-connected');
                    selectedLeft.btn.disabled = true;
                    rightBtn.classList.add('is-connected');
                    rightBtn.disabled = true;

                    connected.set(colorId, {
                        leftBtn: selectedLeft.btn,
                        rightBtn,
                        pathEl,
                        hex: selectedLeft.hex,
                    });

                    clearSelection();
                    badge.textContent = `Соединено: ${connected.size} / ${total}`;

                    if (connected.size >= total) {
                        completed = true;
                        onWin();
                    } else {
                        onProgress(`Соединено! Осталось пар: ${total - connected.size}`, '#007a37');
                    }
                } else {
                    rightBtn.classList.add('is-wrong');
                    if (errorTimer !== null) clearTimeout(errorTimer);
                    errorTimer = setTimeout(() => {
                        errorTimer = null;
                        if (!destroyed) rightBtn.classList.remove('is-wrong');
                    }, 350);
                    clearSelection();
                    onFail('Не тот цвет! Попробуйте соединить одинаковые.');
                }
            };

            const leftHandlers = [];
            const rightHandlers = [];

            leftOrder.forEach((wire) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'wire-node';
                btn.style.background = wire.hex;
                btn.setAttribute('aria-label', `Левый провод: ${wire.name}`);
                btn.dataset.colorId = wire.id;

                const onPointerDown = (e) => {
                    if (destroyed || completed || connected.has(wire.id)) return;
                    e.preventDefault();

                    // Если кликнули по уже выбранному — снимаем выделение
                    if (selectedLeft && selectedLeft.id === wire.id && !dragging) {
                        clearSelection();
                        return;
                    }

                    clearSelection();
                    selectedLeft = { id: wire.id, hex: wire.hex, btn };
                    btn.classList.add('is-selected');
                    dragging = true;

                    activePath = createPath(wire.hex);
                    const p1 = getPinCenter(btn);
                    activePath.setAttribute('d', buildCurveD(p1.x, p1.y, p1.x + 2, p1.y));
                    svg.appendChild(activePath);
                };

                btn.addEventListener('pointerdown', onPointerDown);
                leftHandlers.push({ btn, onPointerDown });
                leftButtons.set(wire.id, btn);
                leftCol.appendChild(btn);
            });

            rightOrder.forEach((wire) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'wire-node';
                btn.style.background = wire.hex;
                btn.setAttribute('aria-label', `Правый провод: ${wire.name}`);
                btn.dataset.colorId = wire.id;

                const onClick = () => {
                    if (destroyed || completed || !selectedLeft) return;
                    tryConnect(wire.id, btn);
                };

                btn.addEventListener('click', onClick);
                rightHandlers.push({ btn, onClick });
                rightButtons.set(wire.id, btn);
                rightCol.appendChild(btn);
            });

            const onPointerMove = (e) => {
                if (!dragging || !selectedLeft || !activePath || destroyed) return;
                const boardRect = board.getBoundingClientRect();
                const p1 = getPinCenter(selectedLeft.btn);
                const x2 = Math.max(0, Math.min(boardRect.width, e.clientX - boardRect.left));
                const y2 = Math.max(0, Math.min(boardRect.height, e.clientY - boardRect.top));
                activePath.setAttribute('d', buildCurveD(p1.x, p1.y, x2, y2));
            };

            const onPointerUp = (e) => {
                if (!dragging || !selectedLeft || destroyed) return;
                dragging = false;

                // Проверяем, отпустили ли указатель над правым контактом
                const elUnderPointer = document.elementFromPoint(e.clientX, e.clientY);
                if (elUnderPointer && elUnderPointer.classList.contains('wire-node') && rightCol.contains(elUnderPointer)) {
                    const colorId = elUnderPointer.dataset.colorId;
                    tryConnect(colorId, elUnderPointer);
                } else {
                    // Оставляем выделение активным, чтобы игрок мог просто кликнуть по правому контакту
                    removeActivePath();
                }
            };

            const onResize = () => {
                if (!destroyed) redrawConnected();
            };

            window.addEventListener('pointermove', onPointerMove);
            window.addEventListener('pointerup', onPointerUp);
            window.addEventListener('resize', onResize);

            onProgress('Соедините одинаковые цвета.', '#374151');

            return {
                destroy() {
                    destroyed = true;
                    completed = true;
                    if (errorTimer !== null) {
                        clearTimeout(errorTimer);
                        errorTimer = null;
                    }
                    removeActivePath();
                    window.removeEventListener('pointermove', onPointerMove);
                    window.removeEventListener('pointerup', onPointerUp);
                    window.removeEventListener('resize', onResize);
                    leftHandlers.forEach(({ btn, onPointerDown }) => btn.removeEventListener('pointerdown', onPointerDown));
                    rightHandlers.forEach(({ btn, onClick }) => btn.removeEventListener('click', onClick));
                    leftButtons.clear();
                    rightButtons.clear();
                    connected.clear();
                },
            };
        },
    };
})();