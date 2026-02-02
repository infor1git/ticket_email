/**
 * GLPI External Portal - Frontend JavaScript CORRIGIDO
 * Arquivo: /var/www/labchecap/glpi/front/chamado_lc.js
 * 
 * ✅ Passa session_token em todos os requests
 * ✅ Verifica Content-Type antes de fazer parse JSON
 * ✅ Validação robusta de erros
 */

// ===== OBTER PARÂMETROS DA URL =====
function getQueryParam(param) {
    const urlParams = new URLSearchParams(window.location.search);
    return urlParams.get(param) || '';
}

// Capturar o token da URL
const SESSION_TOKEN = getQueryParam('session_token');

// URL base para requisições (sem parâmetros)
const API_BASE = window.location.href.split('?')[0];

let selectedTicketId = null;

// ===== FUNÇÕES UTILITÁRIAS =====

function showMessage(msg, type = 'info') {
    const msgEl = document.getElementById('message');
    msgEl.textContent = msg;
    msgEl.className = `message show ${type}`;
    console.log(`[${type.toUpperCase()}] ${msg}`);
    
    setTimeout(() => {
        msgEl.classList.remove('show');
    }, 5000);
}

function updateFileList() {
    const fileListEl = document.getElementById('fileList');
    fileListEl.innerHTML = '';
    const files = document.getElementById('attachments').files;

    if (files.length > 5) {
        showMessage('Máximo de 5 arquivos permitido', 'error');
        document.getElementById('attachments').value = '';
        return;
    }

    for (let i = 0; i < files.length; i++) {
        const file = files[i];
        const size = (file.size / 1024 / 1024).toFixed(2);
        
        const item = document.createElement('div');
        item.className = 'file-item';
        item.innerHTML = `
            <span>📄 ${file.name} (${size}MB)</span>
            <button type="button">✕</button>
        `;
        
        item.querySelector('button').addEventListener('click', (e) => {
            e.preventDefault();
            const newFiles = new DataTransfer();
            
            for (let j = 0; j < files.length; j++) {
                if (j !== i) {
                    newFiles.items.add(files[j]);
                }
            }
            
            document.getElementById('attachments').files = newFiles.files;
            updateFileList();
        });
        
        fileListEl.appendChild(item);
    }
}

// ===== SETUP FILE UPLOAD =====

function setupFileUpload() {
    const fileButton = document.getElementById('fileButton');
    const fileInput = document.getElementById('attachments');

    fileButton.addEventListener('click', () => {
        fileInput.click();
    });

    fileButton.addEventListener('dragover', (e) => {
        e.preventDefault();
        fileButton.classList.add('dragover');
    });

    fileButton.addEventListener('dragleave', () => {
        fileButton.classList.remove('dragover');
    });

    fileButton.addEventListener('drop', (e) => {
        e.preventDefault();
        fileButton.classList.remove('dragover');
        fileInput.files = e.dataTransfer.files;
        updateFileList();
    });

    fileInput.addEventListener('change', updateFileList);
}

// ===== SETUP TICKET FORM =====

function setupTicketForm() {
    const form = document.getElementById('ticketForm');
    
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        
        const btn = form.querySelector('button[type="submit"]');
        const resetBtn = form.querySelector('button[type="reset"]');
        btn.disabled = true;
        resetBtn.disabled = true;

        try {
            showMessage('Abrindo chamado...', 'info');

            const formData = new FormData();
            // ✅ ADICIONA session_token ao POST
            formData.append('session_token', SESSION_TOKEN);
            formData.append('action', 'create_ticket');
            formData.append('title', document.getElementById('title').value);
            formData.append('requester_name', document.getElementById('requesterName').value);
            formData.append('requester_email', document.getElementById('requesterEmail').value);
            formData.append('requester_phone', document.getElementById('requesterPhone').value);
            formData.append('description', document.getElementById('description').value);
            formData.append('observer_email', document.getElementById('observerEmail').value);

            const files = document.getElementById('attachments').files;
            for (let i = 0; i < files.length; i++) {
                formData.append('attachments[]', files[i]);
            }

            const response = await fetch(API_BASE, {
                method: 'POST',
                body: formData
            });

            // ✅ VERIFICA Content-Type antes de fazer parse
            const contentType = response.headers.get('content-type');
            if (!contentType || !contentType.includes('application/json')) {
                const text = await response.text();
                console.error('Resposta não-JSON:', text.substring(0, 500));
                throw new Error('Servidor retornou resposta inválida (esperava JSON)');
            }

            const data = await response.json();

            if (data.success) {
                showMessage(`✓ ${data.message}`, 'success');
                form.reset();
                document.getElementById('fileList').innerHTML = '';
            } else {
                showMessage('Erro: ' + data.error, 'error');
            }
        } catch (err) {
            showMessage('Erro: ' + err.message, 'error');
            console.error('Erro completo:', err);
        } finally {
            btn.disabled = false;
            resetBtn.disabled = false;
        }
    });
}

// ===== SETUP CONSULT BUTTON =====

function setupConsultButton() {
    const btn = document.getElementById('consultButton');
    
    btn.addEventListener('click', async function() {
        this.disabled = true;
        const container = document.getElementById('ticketsContainer');

        try {
            showMessage('Buscando seus chamados...', 'info');

            const formData = new FormData();
            // ✅ ADICIONA session_token ao POST
            formData.append('session_token', SESSION_TOKEN);
            formData.append('action', 'get_tickets');

            const response = await fetch(API_BASE, {
                method: 'POST',
                body: formData
            });

            // ✅ VERIFICA Content-Type antes de fazer parse
            const contentType = response.headers.get('content-type');
            if (!contentType || !contentType.includes('application/json')) {
                const text = await response.text();
                console.error('Resposta não-JSON:', text.substring(0, 500));
                throw new Error('Servidor retornou resposta inválida (esperava JSON)');
            }

            const data = await response.json();

            if (data.success) {
                renderTickets(data.tickets || []);
                container.classList.remove('hidden');
                showMessage('Chamados carregados!', 'success');
            } else {
                showMessage('Erro: ' + data.error, 'error');
            }
        } catch (err) {
            showMessage('Erro: ' + err.message, 'error');
            console.error('Erro completo:', err);
        } finally {
            this.disabled = false;
        }
    });
}

// ===== RENDER TICKETS =====

function renderTickets(tickets) {
    const listEl = document.getElementById('ticketsList');
    listEl.innerHTML = '';

    if (!tickets || tickets.length === 0) {
        listEl.innerHTML = '<p style="text-align:center; grid-column: 1/-1; color: #999; padding: 40px 20px;">Nenhum chamado encontrado.</p>';
        return;
    }

    tickets.forEach(ticket => {
        const card = document.createElement('div');
        card.className = 'ticket-card';
        
        // Extrair dados do ticket
        const ticketId = ticket[0] || 'N/A';
        const ticketTitle = ticket[1] || '(Sem título)';
        const ticketDate = ticket[2] ? formatDate(ticket[2]) : 'N/A';
        
        card.innerHTML = `
            <div class="ticket-id">#${ticketId}</div>
            <div class="ticket-title">${escapeHtml(ticketTitle)}</div>
            <div class="ticket-date">${escapeHtml(ticketDate)}</div>
        `;
        
        card.addEventListener('click', () => selectTicket(ticketId, card));
        listEl.appendChild(card);
    });
}

// ===== SELECT TICKET =====

function selectTicket(ticketId, cardEl) {
    document.querySelectorAll('.ticket-card').forEach(c => {
        c.classList.remove('selected');
    });
    
    cardEl.classList.add('selected');
    selectedTicketId = ticketId;
    
    document.getElementById('responseSection').classList.remove('hidden');
    document.getElementById('replyContent').focus();
}

// ===== SETUP REPLY FORM =====

function setupReplyForm() {
    const form = document.getElementById('replyForm');
    const cancelBtn = document.getElementById('cancelReply');

    cancelBtn.addEventListener('click', () => {
        document.getElementById('responseSection').classList.add('hidden');
        document.querySelectorAll('.ticket-card').forEach(c => {
            c.classList.remove('selected');
        });
        selectedTicketId = null;
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();

        if (!selectedTicketId) {
            showMessage('Nenhum chamado selecionado!', 'error');
            return;
        }

        const btn = form.querySelector('button[type="submit"]');
        btn.disabled = true;

        try {
            showMessage('Enviando resposta...', 'info');

            const formData = new FormData();
            // ✅ ADICIONA session_token ao POST
            formData.append('session_token', SESSION_TOKEN);
            formData.append('action', 'add_followup');
            formData.append('ticket_id', selectedTicketId);
            formData.append('content', document.getElementById('replyContent').value);

            const response = await fetch(API_BASE, {
                method: 'POST',
                body: formData
            });

            // ✅ VERIFICA Content-Type antes de fazer parse
            const contentType = response.headers.get('content-type');
            if (!contentType || !contentType.includes('application/json')) {
                const text = await response.text();
                console.error('Resposta não-JSON:', text.substring(0, 500));
                throw new Error('Servidor retornou resposta inválida (esperava JSON)');
            }

            const data = await response.json();

            if (data.success) {
                showMessage('✓ Resposta enviada com sucesso!', 'success');
                document.getElementById('replyContent').value = '';
                document.getElementById('responseSection').classList.add('hidden');
                document.querySelectorAll('.ticket-card').forEach(c => {
                    c.classList.remove('selected');
                });
                selectedTicketId = null;
            } else {
                showMessage('Erro: ' + data.error, 'error');
            }
        } catch (err) {
            showMessage('Erro: ' + err.message, 'error');
            console.error('Erro completo:', err);
        } finally {
            btn.disabled = false;
        }
    });
}

// ===== UTILITY FUNCTIONS =====

function formatDate(dateStr) {
    try {
        const date = new Date(dateStr);
        return date.toLocaleDateString('pt-BR', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    } catch (e) {
        return dateStr;
    }
}

function escapeHtml(text) {
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return text.replace(/[&<>"']/g, m => map[m]);
}

// ===== DEBUG =====
console.log('✅ Sistema de Chamados inicializado');
console.log('Session Token:', SESSION_TOKEN ? 'Presente' : '❌ AUSENTE');
console.log('API Base:', API_BASE);

// ===== INITIALIZE =====

document.addEventListener('DOMContentLoaded', () => {
    setupFileUpload();
    setupTicketForm();
    setupConsultButton();
    setupReplyForm();
    
    console.log('✅ Todos os handlers configurados');
});