(() => {
    const app = document.getElementById('chat-app');
    if (!app) return;

    const form = document.getElementById('chat-form');
    const input = document.getElementById('chat-input');
    const sendBtn = document.getElementById('chat-send-btn');
    const messagesBox = document.getElementById('chat-messages');
    const typingEl = document.getElementById('typing-indicator');
    const priceEl = document.getElementById('deal-current-price');
    const leftEl = document.getElementById('deal-messages-left');
    const moodBadge = document.getElementById('bot-mood-badge');
    const confirmBtn = document.getElementById('btn-confirm-deal');
    const cancelBtn = document.getElementById('btn-cancel-deal');
    const headerBalance = document.getElementById('header-balance');

    const messageUrl = app.dataset.messageUrl;
    const confirmLabel = app.dataset.confirmLabel || 'Принять за';
    const returnUrl = app.dataset.returnUrl || '/market';

    const formatRub = (num) => {
        const val = Number(num || 0);
        return Math.round(val).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' ₽';
    };

    const appendMessage = (sender, text) => {
        const div = document.createElement('div');
        div.className = `msg msg-${sender}`;
        // Безопасная вставка: только textContent (защита от XSS)
        div.textContent = text;
        messagesBox.appendChild(div);
        messagesBox.scrollTop = messagesBox.scrollHeight;
    };

    const updateMood = (mood, label) => {
        if (!moodBadge || !mood) return;
        moodBadge.className = `mood-badge mood-${mood}`;
        moodBadge.textContent = label || mood;
    };

    const lockChat = () => {
        input.disabled = true;
        sendBtn.disabled = true;
        confirmBtn.disabled = true;
        cancelBtn.disabled = true;
    };

    messagesBox.scrollTop = messagesBox.scrollHeight;

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const text = input.value.trim();
        if (!text || sendBtn.disabled) return;

        appendMessage('user', text);
        input.value = '';
        input.disabled = true;
        sendBtn.disabled = true;
        typingEl.style.display = 'block';

        try {
            const res = await fetch(messageUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ message: text }),
            });

            const data = await res.json();

            if (!res.ok || !data.ok) {
                appendMessage('system', data.error || 'Связь прервалась, повтори ещё раз.');
                return;
            }

            appendMessage(data.sender || 'bot', data.reply);
            updateMood(data.mood, data.moodLabel);

            if (typeof data.currentPrice !== 'undefined') {
                const formatted = formatRub(data.currentPrice);
                priceEl.textContent = formatted;
                confirmBtn.textContent = `${confirmLabel} ${formatted}`;
            }

            if (typeof data.messagesLeft !== 'undefined') {
                leftEl.textContent = `${data.messagesLeft} / 15`;
            }

            if (data.dealBroken) {
                lockChat();
                appendMessage('system', 'Сделка закрыта.');
            }
        } catch (err) {
            appendMessage('system', 'Ошибка соединения с сервером. Попробуйте ещё раз.');
        } finally {
            typingEl.style.display = 'none';
            if (app.dataset.active === '1' && !confirmBtn.disabled) {
                input.disabled = false;
                sendBtn.disabled = false;
                input.focus();
            }
        }
    });

    confirmBtn?.addEventListener('click', async () => {
        confirmBtn.disabled = true;
        cancelBtn.disabled = true;
        try {
            const res = await fetch(confirmBtn.dataset.url, { method: 'POST' });
            const data = await res.json();
            if (data.ok) {
                if (headerBalance && typeof data.balance !== 'undefined') {
                    headerBalance.textContent = formatRub(data.balance);
                }
                lockChat();
                window.location.href = returnUrl;
            } else {
                appendMessage('system', data.error || 'Не удалось завершить сделку.');
                confirmBtn.disabled = false;
                cancelBtn.disabled = false;
            }
        } catch (err) {
            appendMessage('system', 'Ошибка сети.');
            confirmBtn.disabled = false;
            cancelBtn.disabled = false;
        }
    });

    cancelBtn?.addEventListener('click', async () => {
        confirmBtn.disabled = true;
        cancelBtn.disabled = true;
        try {
            const res = await fetch(cancelBtn.dataset.url, { method: 'POST' });
            const data = await res.json();
            if (data.ok) {
                lockChat();
                window.location.href = returnUrl;
            } else {
                appendMessage('system', data.error || 'Не удалось отменить сделку.');
                confirmBtn.disabled = false;
                cancelBtn.disabled = false;
            }
        } catch (err) {
            appendMessage('system', 'Ошибка сети.');
            confirmBtn.disabled = false;
            cancelBtn.disabled = false;
        }
    });
})();