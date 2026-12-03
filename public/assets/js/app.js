// AgentFin — scripts gerais

// Itens marcados como "em breve" não navegam.
document.querySelectorAll('[aria-disabled="true"]').forEach((el) => {
    el.addEventListener('click', (event) => event.preventDefault());
});

// Pede confirmação antes de enviar formulários com data-confirm (ex.: excluir).
document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
});

// Formulário de lançamento
(() => {
    const form = document.getElementById('transaction-form');
    if (!form) return;

    const category = form.querySelector('#category_id');
    const merchantLabel = form.querySelector('label[for="merchant"]');
    const typeInputs = form.querySelectorAll('input[name="type"]');
    const amount = form.querySelector('#amount');

    // Mostra só as categorias do tipo escolhido (despesa ou receita).
    const applyType = () => {
        const type = form.querySelector('input[name="type"]:checked')?.value || 'despesa';
        category.querySelectorAll('option[data-type]').forEach((opt) => {
            const show = opt.dataset.type === type;
            opt.hidden = !show;
            opt.disabled = !show;
        });
        const selected = category.selectedOptions[0];
        if (selected && selected.dataset.type && selected.dataset.type !== type) {
            category.value = '';
        }
        merchantLabel.textContent = merchantLabel.dataset['label' + type.charAt(0).toUpperCase() + type.slice(1)];
        form.dataset.type = type;
    };
    typeInputs.forEach((input) => input.addEventListener('change', applyType));
    applyType();

    // Formata o valor ao sair do campo: "1250,5" -> "1.250,50".
    amount.addEventListener('blur', () => {
        let v = amount.value.replace(/[^\d,.]/g, '');
        if (!v) return;
        if (v.includes(',')) {
            v = v.replace(/\./g, '').replace(',', '.');
        } else if (/^\d{1,3}(\.\d{3})+$/.test(v)) {
            v = v.replace(/\./g, ''); // "1.250" = mil duzentos e cinquenta
        }
        const n = Number.parseFloat(v);
        if (Number.isFinite(n)) {
            amount.value = n.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
    });
})();

// Recibo: reduz a foto no celular, envia e preenche o formulário com o que a IA leu.
(() => {
    const form = document.getElementById('transaction-form');
    const fileInput = document.getElementById('receipt-file');
    if (!form || !fileInput) return;

    const button = document.getElementById('receipt-button');
    const loading = document.getElementById('receipt-loading');
    const preview = document.getElementById('receipt-preview');
    const img = document.getElementById('receipt-img');
    const status = document.getElementById('receipt-status');
    const hint = document.getElementById('receipt-hint');
    const alertBox = document.getElementById('receipt-alert');
    const token = document.getElementById('receipt_token');
    const csrf = form.querySelector('input[name="_csrf"]').value;
    const MAX_SIDE = 1600;

    const showAlert = (type, text) => {
        alertBox.className = `alert glass-alert alert-${type}`;
        alertBox.textContent = text;
    };

    // Redesenha a imagem num canvas de no máximo 1600px e gera um JPEG.
    // Isso também converte fotos HEIC do iPhone, que o navegador consegue abrir.
    const shrink = (file) => new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const image = new Image();
        image.onload = () => {
            const scale = Math.min(1, MAX_SIDE / Math.max(image.width, image.height));
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(image.width * scale);
            canvas.height = Math.round(image.height * scale);
            canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
            URL.revokeObjectURL(url);
            canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('blob'))), 'image/jpeg', 0.85);
        };
        image.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Não consegui abrir essa imagem.')); };
        image.src = url;
    });

    const setField = (name, value) => {
        const el = form.querySelector(`[name="${name}"]`);
        if (el && value !== undefined && value !== null && value !== '') {
            el.value = value;
            el.classList.add('ai-filled');
        }
    };

    // No celular o botão principal abre a câmera; a galeria fica como opção secundária.
    // No computador continua abrindo a escolha de arquivo.
    const camera = document.getElementById('receipt-camera');
    const gallery = document.getElementById('receipt-gallery');
    const phone = window.matchMedia('(max-width: 991.98px)');
    const label = button.querySelector('span');
    const applyMode = () => {
        const mobile = phone.matches && camera;
        label.textContent = mobile ? button.dataset.labelMobile : button.dataset.labelDesktop;
        if (gallery) gallery.hidden = !mobile;
    };
    applyMode();
    phone.addEventListener?.('change', applyMode);

    button.addEventListener('click', () => (phone.matches && camera ? camera : fileInput).click());
    gallery?.addEventListener('click', () => fileInput.click());

    const handle = async (input) => {
        const file = input.files[0];
        input.value = '';
        if (!file) return;

        alertBox.classList.add('d-none');
        button.classList.add('d-none');
        if (gallery) gallery.hidden = true;
        loading.classList.remove('d-none');
        form.querySelectorAll('.ai-filled').forEach((el) => el.classList.remove('ai-filled'));

        try {
            const blob = await shrink(file);
            img.src = URL.createObjectURL(blob);
            preview.classList.remove('d-none');
            status.textContent = 'Enviando…';
            hint.textContent = '';

            const body = new FormData();
            body.append('receipt', blob, 'recibo.jpg');
            const res = await fetch('/api/analyze-receipt.php', {
                method: 'POST',
                headers: { 'X-CSRF-Token': csrf },
                body,
            });
            const data = await res.json().catch(() => ({ ok: false, error: 'Resposta inválida do servidor.' }));
            if (!data.ok) throw new Error(data.error || 'Falha ao enviar o recibo.');

            token.value = data.token;
            const f = data.fields || {};
            if (f.type) {
                const radio = form.querySelector(`input[name="type"][value="${f.type}"]`);
                if (radio) { radio.checked = true; radio.dispatchEvent(new Event('change')); }
            }
            ['amount', 'date', 'category_id', 'merchant', 'description', 'payment_method'].forEach((k) => setField(k, f[k]));

            status.textContent = 'Recibo anexado';
            if (data.warning) {
                showAlert('warning', data.warning);
            } else {
                showAlert('info', 'Li o recibo e preenchi os campos destacados. Confira antes de salvar.');
            }
        } catch (err) {
            showAlert('danger', err.message || 'Não foi possível ler o recibo.');
            if (!token.value) preview.classList.add('d-none');
        } finally {
            loading.classList.add('d-none');
            button.classList.remove('d-none');
            button.classList.replace('btn-camera', 'btn-glass');
            button.dataset.labelMobile = 'Tirar outra foto do recibo';
            button.dataset.labelDesktop = 'Trocar foto do recibo';
            applyMode();
        }
    };
    fileInput.addEventListener('change', () => handle(fileInput));
    camera?.addEventListener('change', () => handle(camera));
})();

// Ao mexer num campo destacado pela IA, o destaque some.
document.getElementById('transaction-form')?.addEventListener('input', (e) => e.target.classList.remove('ai-filled'));
document.getElementById('transaction-form')?.addEventListener('change', (e) => e.target.classList?.remove('ai-filled'));

// App instalável (PWA): registra o service worker
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

// Cartão "Instalar o AgentFin" (página Mais)
(() => {
    const card = document.getElementById('install-card');
    if (!card) return;
    const standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone;
    if (standalone) return; // já está instalado
    const btn = document.getElementById('install-btn');
    const text = document.getElementById('install-text');
    const isIOS = /iphone|ipad|ipod/i.test(navigator.userAgent);
    if (isIOS) {
        text.innerHTML = 'No Safari, toque em <i class="bi bi-box-arrow-up"></i> <strong>Compartilhar</strong> e depois em <strong>Adicionar à Tela de Início</strong>.';
        card.hidden = false;
        return;
    }
    let deferred = null;
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferred = e;
        card.hidden = false;
        btn.hidden = false;
    });
    btn.addEventListener('click', async () => {
        if (!deferred) return;
        deferred.prompt();
        await deferred.userChoice;
        deferred = null;
        card.hidden = true;
    });
    window.addEventListener('appinstalled', () => { card.hidden = true; });
})();

// Filtros que se aplicam sozinhos ao escolher uma opção
document.querySelectorAll('[data-autosubmit]').forEach((el) => {
    el.addEventListener('change', () => el.form && el.form.submit());
});

// Compra parcelada: mostra/esconde os campos e calcula o resumo das parcelas
(() => {
    const box = document.getElementById('installments-box');
    if (!box) return;
    const toggle = document.getElementById('installments_on');
    const count = document.getElementById('installments');
    const preview = document.getElementById('installments-preview');
    const amount = document.getElementById('amount');
    const date = document.getElementById('date');
    const months = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
    const brl = (c) => (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    const toCents = (txt) => {
        let v = (txt || '').replace(/[^\d,.-]/g, '');
        if (v.includes(',')) v = v.replace(/\./g, '').replace(',', '.');
        else if ((v.match(/\./g) || []).length > 1 || /^\d{1,3}\.\d{3}$/.test(v)) v = v.replace(/\./g, '');
        const n = parseFloat(v);
        return Number.isFinite(n) ? Math.round(n * 100) : 0;
    };
    const update = () => {
        box.classList.toggle('is-on', toggle.checked);
        if (!toggle.checked) return;
        const n = Number(count.value) || 2;
        const mode = box.querySelector('input[name="installment_mode"]:checked')?.value || 'total';
        const cents = toCents(amount.value);
        if (!cents) { preview.textContent = 'Digite o valor para ver as parcelas.'; return; }
        const total = mode === 'parcela' ? cents * n : cents;
        const base = Math.floor(total / n), first = base + (total - base * n);
        let last = '';
        if (date.value) {
            const [y, m] = date.value.split('-').map(Number);
            const idx = (m - 1) + (n - 1);
            last = ' · última em ' + months[idx % 12] + '/' + String(y + Math.floor(idx / 12)).slice(2);
        }
        preview.innerHTML = '';
        const strong = document.createElement('strong');
        strong.textContent = n + 'x de ' + brl(base);
        preview.append(strong, document.createTextNode(
            (first !== base ? ' (1ª de ' + brl(first) + ')' : '') + ' · total ' + brl(total) + last));
    };
    [toggle, count, amount, date].forEach((el) => el && el.addEventListener('input', update));
    [toggle, count, date].forEach((el) => el && el.addEventListener('change', update));
    box.querySelectorAll('input[name="installment_mode"]').forEach((el) => el.addEventListener('change', update));
    update();
})();
