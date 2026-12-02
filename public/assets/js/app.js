// AgentFin — scripts gerais

// Itens marcados como "em breve" não navegam.
document.querySelectorAll('[aria-disabled="true"]').forEach((el) => {
    el.addEventListener('click', (event) => event.preventDefault());
});
