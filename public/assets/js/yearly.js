/**
 * Jahresstatistik: Spalten sortieren und Teilen-Links verwalten
 */

document.querySelectorAll('.year-table th.sortable').forEach(th => th.addEventListener('click', () => {
    const table = th.closest('table');
    const col = th.cellIndex;
    const first = th.dataset.first === 'asc' ? 1 : -1;
    const dir = th.dataset.dir ? -th.dataset.dir : first;
    table.querySelectorAll('th').forEach(h => delete h.dataset.dir);
    th.dataset.dir = dir;

    const rows = [...table.tBodies[0].rows];
    rows.sort((a, b) => {
        const x = a.cells[col].dataset.v, y = b.cells[col].dataset.v;
        return dir * (isNaN(x - y) ? x.localeCompare(y, 'de') : x - y);
    });
    rows.forEach((row, i) => {
        row.cells[0].textContent = i + 1;
        table.tBodies[0].append(row);
    });
}));

async function sendShare(body) {
    const response = await fetchJSON('/api/yearly_share.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body)
    });
    if (response.success) {
        location.reload();
    } else {
        alert(response.error || response.message);
    }
}

const shareBox = document.getElementById('shareLinks');
if (shareBox) {
    shareBox.querySelectorAll('.share-url').forEach(input => {
        input.value = `${location.origin}/share.php?t=${input.dataset.token}`;
    });

    shareBox.addEventListener('click', e => {
        const button = e.target.closest('button[data-action]');
        if (!button) return;
        const row = button.closest('.share-row');
        const date = row.querySelector('input[type="date"]').value;
        const token = row.dataset.token;

        if (button.dataset.action === 'copy') {
            navigator.clipboard.writeText(row.querySelector('.share-url').value)
                .then(() => { button.textContent = 'Kopiert'; });
        } else if (button.dataset.action === 'create') {
            sendShare({
                action: 'create',
                guild_id: Number(shareBox.dataset.guild),
                year: Number(shareBox.dataset.year),
                expires_on: date
            });
        } else if (button.dataset.action === 'update') {
            sendShare({ action: 'update', token, expires_on: date });
        } else if (button.dataset.action === 'revoke') {
            confirmDialog('Link sperren? Er funktioniert danach nie wieder.',
                () => sendShare({ action: 'revoke', token }));
        }
    });
}
