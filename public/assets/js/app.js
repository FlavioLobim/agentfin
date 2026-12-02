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
