(function() {
    const style = document.createElement('style');
    style.textContent = `
        /* ============================================
           SUPPORT WIDGET — Единый стиль Estén
        ============================================ */
        #support-widget * {
            box-sizing: border-box;
            font-family: 'Inter', sans-serif;
        }

        /* Круглая кнопка */
        #support-widget-btn {
            position: fixed;
            bottom: 24px;
            right: 24px;
            z-index: 9999;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: linear-gradient(135deg, #5eead4 0%, #4ad4be 100%);
            border: none;
            color: #041418;
            cursor: pointer;
            box-shadow:
                0 8px 24px rgba(94,234,212,0.4),
                0 0 0 1px rgba(255,255,255,0.15) inset,
                0 4px 12px rgba(0,0,0,0.4);
            font-size: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: fixed;
        }
        #support-widget-btn::before {
            content: '';
            position: absolute;
            inset: -4px;
            border-radius: 50%;
            border: 1px solid rgba(94,234,212,0.4);
            animation: supportPulse 2.4s ease-in-out infinite;
            pointer-events: none;
        }
        @keyframes supportPulse {
            0%, 100% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.12); opacity: 0.4; }
        }
        #support-widget-btn:hover {
            transform: translateY(-3px) scale(1.05);
            box-shadow:
                0 14px 32px rgba(94,234,212,0.55),
                0 0 0 1px rgba(255,255,255,0.2) inset;
            filter: brightness(1.08);
        }
        #support-widget-btn:active {
            transform: translateY(-1px) scale(1.02);
        }
        #support-widget-btn svg {
            width: 26px;
            height: 26px;
            stroke: #041418;
        }

        /* Оверлей */
        .support-modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 10000;
            background: rgba(0,0,0,0.75);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .support-modal-overlay.active {
            display: flex;
            animation: supportFadeIn 0.25s ease;
        }
        @keyframes supportFadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        /* Модалка */
        .support-modal {
            background: linear-gradient(160deg, rgba(10,18,36,0.98), rgba(5,8,16,0.98));
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            border-radius: 24px;
            border: 1px solid rgba(94,234,212,0.2);
            box-shadow:
                0 32px 80px rgba(0,0,0,0.7),
                0 0 60px rgba(94,234,212,0.08);
            width: 400px;
            max-width: 100%;
            height: 620px;
            max-height: 85vh;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            animation: supportModalIn 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
        }
        .support-modal::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.5), transparent);
            z-index: 2;
        }
        @keyframes supportModalIn {
            from { opacity: 0; transform: translateY(24px) scale(0.96); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        /* Хедер */
        .support-modal-header {
            padding: 1.1rem 1.5rem;
            border-bottom: 1px solid rgba(255,255,255,0.06);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-shrink: 0;
        }
        .support-modal-header h3 {
            font-family: 'Playfair Display', serif;
            font-size: 1.2rem;
            font-weight: 500;
            color: #5eead4;
            display: flex;
            align-items: center;
            gap: 0.6rem;
            margin: 0;
            letter-spacing: 0.2px;
        }
        .support-modal-header h3::before {
            content: '';
            width: 3px;
            height: 1rem;
            background: linear-gradient(180deg, #5eead4, #3b82f6);
            border-radius: 2px;
            box-shadow: 0 0 10px rgba(94,234,212,0.6);
        }
        .support-modal-header button {
            background: rgba(255,255,255,0.025);
            border: 1px solid rgba(255,255,255,0.08);
            color: #7a8ba3;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            font-size: 1.3rem;
            line-height: 1;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.25s;
            padding: 0;
        }
        .support-modal-header button:hover {
            color: #fff;
            background: rgba(255,255,255,0.06);
            transform: rotate(90deg);
        }

        /* Тело чата */
        .support-modal-body {
            flex: 1;
            overflow-y: auto;
            padding: 1.2rem 1.2rem;
            display: flex;
            flex-direction: column;
            gap: 14px;
        }
        .support-modal-body::-webkit-scrollbar {
            width: 6px;
        }
        .support-modal-body::-webkit-scrollbar-track {
            background: transparent;
        }
        .support-modal-body::-webkit-scrollbar-thumb {
            background: rgba(94,234,212,0.25);
            border-radius: 3px;
        }
        .support-modal-body::-webkit-scrollbar-thumb:hover {
            background: rgba(94,234,212,0.45);
        }

        /* Сообщения */
        .support-message-wrapper {
            display: flex;
            gap: 8px;
            align-items: flex-end;
            animation: msgFadeIn 0.3s ease;
        }
        @keyframes msgFadeIn {
            from { opacity: 0; transform: translateY(8px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .support-message-wrapper.user {
            flex-direction: row-reverse;
        }

        .support-avatar {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: rgba(94,234,212,0.12);
            border: 1px solid rgba(94,234,212,0.25);
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.9rem;
            color: #5eead4;
            overflow: hidden;
            font-weight: 600;
        }
        .support-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .support-message-content {
            max-width: 76%;
            display: flex;
            flex-direction: column;
            gap: 3px;
        }

        .support-sender {
            font-size: 0.72rem;
            color: #5a6a80;
            padding: 0 6px;
            letter-spacing: 0.3px;
            font-weight: 500;
        }

        .support-bubble {
            padding: 9px 14px;
            border-radius: 16px;
            font-size: 0.88rem;
            line-height: 1.5;
            word-wrap: break-word;
            word-break: break-word;
        }

        .user .support-bubble {
            background: linear-gradient(135deg, rgba(94,234,212,0.18), rgba(74,212,190,0.12));
            color: #e8f0fa;
            border-bottom-right-radius: 4px;
            border: 1px solid rgba(94,234,212,0.2);
        }

        .admin .support-bubble {
            background: rgba(255,255,255,0.04);
            color: #e8f0fa;
            border-bottom-left-radius: 4px;
            border: 1px solid rgba(255,255,255,0.06);
        }

        .system .support-bubble {
            background: rgba(94,234,212,0.06);
            color: #7a8ba3;
            font-style: italic;
            font-size: 0.8rem;
            border: 1px dashed rgba(94,234,212,0.15);
            border-radius: 10px;
            text-align: center;
            align-self: center;
            padding: 6px 12px;
        }

        /* Футер */
        .support-modal-footer {
            padding: 1rem 1.2rem 1.2rem;
            border-top: 1px solid rgba(255,255,255,0.06);
            display: flex;
            gap: 8px;
            align-items: flex-end;
            flex-shrink: 0;
            background: rgba(255,255,255,0.01);
        }

        .support-modal-footer textarea {
            flex: 1;
            background: rgba(255,255,255,0.04);
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 14px;
            padding: 10px 14px;
            color: #e8f0fa;
            font-size: 0.88rem;
            font-family: 'Inter', sans-serif;
            resize: none;
            min-height: 44px;
            max-height: 120px;
            outline: none;
            transition: all 0.25s;
            line-height: 1.4;
        }
        .support-modal-footer textarea::placeholder {
            color: #5a6a80;
        }
        .support-modal-footer textarea:focus {
            border-color: rgba(94,234,212,0.6);
            background: rgba(94,234,212,0.04);
            box-shadow: 0 0 0 3px rgba(94,234,212,0.1);
        }
        .support-modal-footer textarea:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        .support-modal-footer textarea::-webkit-scrollbar {
            width: 6px;
        }
        .support-modal-footer textarea::-webkit-scrollbar-thumb {
            background: rgba(94,234,212,0.3);
            border-radius: 3px;
        }

        .support-modal-footer button {
            background: linear-gradient(135deg, #5eead4 0%, #4ad4be 100%);
            color: #041418;
            border: none;
            border-radius: 14px;
            width: 44px;
            height: 44px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow:
                0 6px 18px rgba(94,234,212,0.3),
                inset 0 1px 0 rgba(255,255,255,0.4);
            flex-shrink: 0;
            padding: 0;
        }
        .support-modal-footer button:hover {
            transform: translateY(-2px);
            box-shadow:
                0 10px 24px rgba(94,234,212,0.45),
                inset 0 1px 0 rgba(255,255,255,0.5);
            filter: brightness(1.08);
        }
        .support-modal-footer button:active {
            transform: translateY(0);
        }
        .support-modal-footer button:disabled {
            opacity: 0.4;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        .support-modal-footer button svg {
            width: 18px;
            height: 18px;
            stroke: #041418;
            stroke-width: 2.5;
        }

        /* Мобильная адаптация */
        @media (max-width: 480px) {
            #support-widget-btn {
                width: 54px;
                height: 54px;
                bottom: 18px;
                right: 18px;
            }
            #support-widget-btn svg {
                width: 22px;
                height: 22px;
            }
            .support-modal {
                width: 100%;
                height: 90vh;
                max-height: 90vh;
                border-radius: 20px;
            }
            .support-modal-header h3 {
                font-size: 1.05rem;
            }
            .support-modal-body {
                padding: 1rem;
                gap: 10px;
            }
            .support-message-content {
                max-width: 82%;
            }
            .support-bubble {
                font-size: 0.85rem;
                padding: 8px 12px;
            }
            .support-modal-footer {
                padding: 0.8rem 1rem 1rem;
            }
        }
    `;
    document.head.appendChild(style);

    const widgetHTML = `
        <div id="support-widget">
            <button id="support-widget-btn" title="Поддержка" aria-label="Открыть чат поддержки">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                </svg>
            </button>
            <div class="support-modal-overlay" id="supportModalOverlay">
                <div class="support-modal">
                    <div class="support-modal-header">
                        <h3>Поддержка</h3>
                        <button id="supportModalClose" aria-label="Закрыть">&times;</button>
                    </div>
                    <div class="support-modal-body" id="supportModalBody"></div>
                    <div class="support-modal-footer" id="supportModalFooter">
                        <textarea id="userMsgInput" rows="1" placeholder="Введите сообщение..."></textarea>
                        <button id="userSendBtn" aria-label="Отправить">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="22" y1="2" x2="11" y2="13"/>
                                <polygon points="22 2 15 22 11 13 2 9 22 2"/>
                            </svg>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;
    document.body.insertAdjacentHTML('beforeend', widgetHTML);

    const btn = document.getElementById('support-widget-btn');
    const overlay = document.getElementById('supportModalOverlay');
    const closeBtn = document.getElementById('supportModalClose');
    const body = document.getElementById('supportModalBody');
    const footer = document.getElementById('supportModalFooter');
    const msgInput = document.getElementById('userMsgInput');
    const sendBtn = document.getElementById('userSendBtn');

    let currentTicketId = null;
    let ticketStatus = null;
    let pollTimer = null;
    let botState = 'idle';
    let botSubject = '';

    function getAvatarHTML(avatar, username, isAdmin) {
        if (isAdmin) {
            return `<div class="support-avatar" style="background:linear-gradient(135deg,#5eead4,#4ad4be); color:#041418; border-color:transparent;">🔧</div>`;
        }
        if (avatar) {
            return `<div class="support-avatar"><img src="../avatars/${avatar}" alt=""></div>`;
        }
        const letter = (username || 'U')[0].toUpperCase();
        return `<div class="support-avatar">${letter}</div>`;
    }

    function getSenderName(msg) {
        if (msg.is_admin) return msg.support_role || 'Поддержка';
        return msg.username || 'Вы';
    }

    btn.addEventListener('click', () => {
        overlay.classList.add('active');
        document.body.style.overflow = 'hidden';
        initChat();
    });
    closeBtn.addEventListener('click', () => {
        overlay.classList.remove('active');
        document.body.style.overflow = '';
        stopPoll();
    });
    overlay.addEventListener('click', (e) => {
        if (e.target === overlay) {
            overlay.classList.remove('active');
            document.body.style.overflow = '';
            stopPoll();
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && overlay.classList.contains('active')) {
            overlay.classList.remove('active');
            document.body.style.overflow = '';
            stopPoll();
        }
    });

    async function initChat() {
        body.innerHTML = '';
        addSystemMessage('Загрузка...');
        try {
            const resp = await fetch('support_handler.php?action=get_active_ticket');
            const ticket = await resp.json();
            if (ticket && (ticket.status === 'open' || ticket.status === 'in_progress')) {
                currentTicketId = ticket.id;
                ticketStatus = ticket.status;
                botState = 'chatting';
                loadMessages(currentTicketId);
            } else {
                currentTicketId = null;
                ticketStatus = null;
                startBotConversation();
            }
        } catch (e) {
            body.innerHTML = '';
            addSystemMessage('Ошибка соединения.');
        }
    }

    function startBotConversation() {
        botState = 'collecting_subject';
        botSubject = '';
        body.innerHTML = '';
        addBotMessage('Здравствуйте! Я ассистент поддержки. Опишите суть проблемы одним предложением.');
        enableInput();
    }

    sendBtn.addEventListener('click', () => sendUserMessage());
    msgInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendUserMessage();
        }
    });

    // Авто-увеличение высоты textarea
    msgInput.addEventListener('input', function() {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 120) + 'px';
    });

    async function sendUserMessage() {
        const text = msgInput.value.trim();
        if (!text) return;
        msgInput.value = '';
        msgInput.style.height = 'auto';
        addUserMessage(text, null, 'Вы');

        if (botState === 'collecting_subject') {
            botSubject = text;
            botState = 'collecting_description';
            setTimeout(() => addBotMessage('Спасибо! Теперь расскажите подробнее: что случилось, какие шаги привели к проблеме?'), 500);
        } else if (botState === 'collecting_description') {
            botState = 'chatting';
            disableInput();
            try {
                const resp = await fetch('support_handler.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: new URLSearchParams({ action: 'send_message', subject: botSubject, message: text })
                });
                const data = await resp.json();
                if (data.success) {
                    currentTicketId = data.ticket_id;
                    ticketStatus = 'open';
                    addBotMessage('Ваше обращение зарегистрировано. Ожидайте ответа администратора.');
                    enableInput();
                    startPolling(currentTicketId);
                } else {
                    addBotMessage('Произошла ошибка при создании заявки. Попробуйте позже.');
                    enableInput();
                }
            } catch (e) {
                addBotMessage('Ошибка соединения.');
                enableInput();
            }
        } else if (botState === 'chatting') {
            if (!currentTicketId) return;
            disableInput();
            await fetch('support_handler.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: new URLSearchParams({ action: 'send_message', ticket_id: currentTicketId, message: text })
            });
            enableInput();
            loadMessages(currentTicketId);
        }
    }

    function addBotMessage(text) {
        const wrapper = document.createElement('div');
        wrapper.className = 'support-message-wrapper admin';
        wrapper.innerHTML = `
            <div class="support-avatar" style="background:linear-gradient(135deg,#5eead4,#4ad4be); color:#041418; border-color:transparent;">🤖</div>
            <div class="support-message-content">
                <span class="support-sender">Ассистент поддержки</span>
                <div class="support-bubble">${text}</div>
            </div>`;
        body.appendChild(wrapper);
        body.scrollTop = body.scrollHeight;
    }

    function addUserMessage(text, avatar, username) {
        const wrapper = document.createElement('div');
        wrapper.className = 'support-message-wrapper user';
        wrapper.innerHTML = `
            ${getAvatarHTML(avatar, username, false)}
            <div class="support-message-content">
                <span class="support-sender">${username || 'Вы'}</span>
                <div class="support-bubble">${text}</div>
            </div>`;
        body.appendChild(wrapper);
        body.scrollTop = body.scrollHeight;
    }

    function addSystemMessage(text) {
        const wrapper = document.createElement('div');
        wrapper.className = 'support-message-wrapper system';
        wrapper.innerHTML = `<div class="support-bubble">${text}</div>`;
        body.appendChild(wrapper);
        body.scrollTop = body.scrollHeight;
    }

    function addAdminMessage(msg) {
        const wrapper = document.createElement('div');
        wrapper.className = 'support-message-wrapper admin';
        wrapper.innerHTML = `
            <div class="support-avatar" style="background:linear-gradient(135deg,#5eead4,#4ad4be); color:#041418; border-color:transparent;">🔧</div>
            <div class="support-message-content">
                <span class="support-sender">${getSenderName(msg)}</span>
                <div class="support-bubble">${msg.message}</div>
            </div>`;
        body.appendChild(wrapper);
        body.scrollTop = body.scrollHeight;
    }

    async function loadMessages(ticketId) {
        try {
            const resp = await fetch(`support_handler.php?action=get_messages&ticket_id=${ticketId}`);
            const data = await resp.json();
            body.innerHTML = '';
            if (data.ticket && data.ticket.status === 'in_progress' && ticketStatus === 'open') {
                addSystemMessage('🔔 Администратор подключился к чату');
            }
            ticketStatus = data.ticket?.status;
            data.messages.forEach(m => {
                if (m.is_admin) addAdminMessage(m);
                else addUserMessage(m.message, m.avatar, m.username);
            });
            if (data.ticket?.status === 'closed') {
                addSystemMessage('Тикет закрыт.');
                footer.style.display = 'none';
                stopPoll();
            } else {
                footer.style.display = 'flex';
                startPolling(ticketId);
            }
        } catch (e) {
            body.innerHTML = '';
            addSystemMessage('Ошибка загрузки.');
        }
    }

    function enableInput() {
        msgInput.disabled = false;
        sendBtn.disabled = false;
    }
    function disableInput() {
        msgInput.disabled = true;
        sendBtn.disabled = true;
    }
    function startPolling(ticketId) {
        stopPoll();
        pollTimer = setInterval(() => loadMessages(ticketId), 7000);
    }
    function stopPoll() {
        if (pollTimer) clearInterval(pollTimer);
    }
})();