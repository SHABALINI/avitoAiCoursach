(() => {
    const modal = document.getElementById('minigame-modal');
    if (!modal) return;

    const titleEl = document.getElementById('minigame-item-title');
    const hitsEl = document.getElementById('minigame-hits');
    const zoneEl = document.getElementById('game-zone');
    const cursorEl = document.getElementById('game-cursor');
    const feedbackEl = document.getElementById('minigame-feedback');
    const stopBtn = document.getElementById('minigame-stop-btn');
    const closeBtn = document.getElementById('minigame-close-btn');

    let claimUrl = '';
    let hits = 0;
    let pos = 0;
    let dir = 1;
    let speed = 1.6;
    let zoneStart = 38;
    let zoneWidth = 22;
    let rafId = null;
    let running = false;

    const randomizeZone = () => {
        zoneWidth = Math.max(14, 24 - hits * 3);
        zoneStart = 12 + Math.random() * (76 - zoneWidth);
        zoneEl.style.left = `${zoneStart}%`;
        zoneEl.style.width = `${zoneWidth}%`;
        speed = 1.5 + hits * 0.45;
    };

    const tick = () => {
        if (!running) return;
        pos += dir * speed;
        if (pos >= 98) {
            pos = 98;
            dir = -1;
        } else if (pos <= 0) {
            pos = 0;
            dir = 1;
        }
        cursorEl.style.left = `${pos}%`;
        rafId = requestAnimationFrame(tick);
    };

    const stopLoop = () => {
        running = false;
        if (rafId !== null) {
            cancelAnimationFrame(rafId);
            rafId = null;
        }
    };

    const openModal = (btn) => {
        claimUrl = btn.dataset.claimUrl;
        titleEl.textContent = btn.dataset.lotTitle || '';
        hits = 0;
        hitsEl.textContent = '0';
        feedbackEl.textContent = '';
        stopBtn.disabled = false;
        pos = 0;
        dir = 1;
        randomizeZone();
        modal.classList.add('open');
        running = true;
        tick();
    };

    const closeModal = () => {
        stopLoop();
        modal.classList.remove('open');
    };

    document.querySelectorAll('.js-open-minigame').forEach((btn) => {
        btn.addEventListener('click', () => openModal(btn));
    });

    closeBtn.addEventListener('click', closeModal);

    stopBtn.addEventListener('click', async () => {
        if (!running) return;

        if (pos >= zoneStart && pos <= zoneStart + zoneWidth) {
            hits++;
            hitsEl.textContent = String(hits);
            feedbackEl.style.color = '#007a37';
            feedbackEl.textContent = hits < 3 ? 'Точно! Ещё раз!' : 'Победа! Забираем товар...';

            if (hits >= 3) {
                stopLoop();
                stopBtn.disabled = true;
                try {
                    const res = await fetch(claimUrl, { method: 'POST' });
                    const data = await res.json();
                    if (data.ok) {
                        setTimeout(() => window.location.reload(), 650);
                    } else {
                        feedbackEl.style.color = '#dc2626';
                        feedbackEl.textContent = data.error || 'Не удалось получить товар.';
                    }
                } catch (err) {
                    feedbackEl.style.color = '#dc2626';
                    feedbackEl.textContent = 'Ошибка сети.';
                }
            } else {
                randomizeZone();
            }
        } else {
            hits = 0;
            hitsEl.textContent = '0';
            feedbackEl.style.color = '#dc2626';
            feedbackEl.textContent = 'Мимо! Серия сброшена, попробуй снова.';
            randomizeZone();
        }
    });
})();