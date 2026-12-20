(() => {
    window.MiniGames = window.MiniGames || {};

    const modal = document.getElementById('minigame-modal');
    if (!modal) return;

    const headingEl = document.getElementById('minigame-heading');
    const titleEl = document.getElementById('minigame-item-title');
    const mountEl = document.getElementById('minigame-mount');
    const feedbackEl = document.getElementById('minigame-feedback');
    const closeBtn = document.getElementById('minigame-close-btn');

    let activeInstance = null;
    let claiming = false;

    const destroyCurrent = () => {
        if (activeInstance && typeof activeInstance.destroy === 'function') {
            activeInstance.destroy();
        }
        activeInstance = null;
        mountEl.replaceChildren();
    };

    const closeModal = () => {
        destroyCurrent();
        claiming = false;
        if (modal.contains(document.activeElement)) {
            document.activeElement.blur();
        }
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
    };

    const openModal = (btn) => {
        destroyCurrent();
        claiming = false;

        const gameKey = btn.dataset.minigame || 'timing';
        const claimUrl = btn.dataset.claimUrl;
        const game = window.MiniGames[gameKey] || window.MiniGames.timing;

        if (!game) {
            alert(`Мини-игра "${gameKey}" ещё не подключена.`);
            return;
        }

        headingEl.textContent = game.title;
        titleEl.textContent = btn.dataset.lotTitle || '';
        feedbackEl.textContent = '';

        modal.removeAttribute('aria-hidden');
        modal.classList.add('open');

        activeInstance = game.mount(mountEl, {
            onProgress(text, color = '#374151') {
                feedbackEl.style.color = color;
                feedbackEl.textContent = text;
            },
            onFail(text) {
                feedbackEl.style.color = '#dc2626';
                feedbackEl.textContent = text;
            },
            async onWin() {
                if (claiming) return;
                claiming = true;
                feedbackEl.style.color = '#007a37';
                feedbackEl.textContent = 'Победа! Забираем товар...';
                try {
                    const res = await fetch(claimUrl, { method: 'POST' });
                    const data = await res.json();
                    if (data.ok) {
                        setTimeout(() => window.location.reload(), 650);
                    } else {
                        claiming = false;
                        feedbackEl.style.color = '#dc2626';
                        feedbackEl.textContent = data.error || 'Не удалось получить товар.';
                    }
                } catch (err) {
                    claiming = false;
                    feedbackEl.style.color = '#dc2626';
                    feedbackEl.textContent = 'Ошибка сети.';
                }
            },
        });
    };

    document.querySelectorAll('.js-open-minigame').forEach((btn) => {
        btn.addEventListener('click', () => openModal(btn));
    });

    closeBtn.addEventListener('click', closeModal);
})();