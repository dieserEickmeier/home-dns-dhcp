function toast(msg, isError = false) {
    const el = document.getElementById('toast');
    el.textContent = msg;
    el.className = isError ? 'show error' : 'show';
    setTimeout(() => { el.className = ''; }, 2500);
}

async function api(url, opts = {}) {
    const res = await fetch(url, {
        headers: { 'Content-Type': 'application/json' },
        ...opts,
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        throw new Error(data.error || 'Fehler');
    }
    return data;
}

// --- Tabs ---
document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
        btn.classList.add('active');
        document.getElementById('tab-' + btn.dataset.tab).classList.add('active');
        if (btn.dataset.tab === 'querylog') {
            querylogPage = 1;
            startQueryLogRefresh();
        } else {
            stopQueryLogRefresh();
        }
        if (btn.dataset.tab === 'dhcp') {
            loadDhcpReservations();
        }
    });
});

// --- Records ---
const recordForm = document.getElementById('record-form');
const recordsBody = document.querySelector('#records-table tbody');
const devicesBody = document.querySelector('#devices-table tbody');
const cancelEditBtn = document.getElementById('record-cancel-edit');

function badge(source) {
    const map = { manual: 'Manuell', dhcp: 'Auto (DHCP)', system: 'System' };
    return `<span class="badge badge-${source}">${map[source] || source}</span>`;
}

async function loadRecords() {
    const data = await api('/api/records.php');
    document.getElementById('zone-name-display').textContent = data.zone;

    recordsBody.innerHTML = '';
    devicesBody.innerHTML = '';

    data.records.forEach(r => {
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>${r.name}</td>
            <td>${r.type}</td>
            <td>${r.content}</td>
            <td>${r.ttl}</td>
            <td>${badge(r.source)}</td>
            <td>
                <button class="row-action edit" data-id="${r.id}">Bearbeiten</button>
                <button class="row-action" data-id="${r.id}" data-del="1">Löschen</button>
            </td>`;
        recordsBody.appendChild(tr);

        if (r.source === 'dhcp') {
            const dtr = document.createElement('tr');
            dtr.innerHTML = `
                <td>${r.name}</td>
                <td>${r.content}</td>
                <td>${r.mac || ''}</td>
                <td><button class="row-action" data-id="${r.id}" data-del="1">Entfernen</button></td>`;
            devicesBody.appendChild(dtr);
        }
    });

    recordsBody.querySelectorAll('[data-del]').forEach(b => b.addEventListener('click', onDeleteRecord));
    recordsBody.querySelectorAll('.edit').forEach(b => b.addEventListener('click', onEditRecord));
    devicesBody.querySelectorAll('[data-del]').forEach(b => b.addEventListener('click', onDeleteRecord));

    window._records = data.records;
}

async function onDeleteRecord(e) {
    const id = e.target.dataset.id;
    if (!confirm('Diesen Eintrag wirklich löschen?')) return;
    try {
        await api('/api/records.php?id=' + id, { method: 'DELETE' });
        toast('Eintrag gelöscht');
        loadRecords();
    } catch (err) {
        toast(err.message, true);
    }
}

function onEditRecord(e) {
    const id = e.target.dataset.id;
    const rec = window._records.find(r => String(r.id) === String(id));
    if (!rec) return;
    const zone = document.getElementById('zone-name-display').textContent;
    const shortName = rec.name.endsWith('.' + zone) ? rec.name.slice(0, -(zone.length + 1)) : rec.name;
    recordForm.id.value = rec.id;
    recordForm.name.value = shortName;
    recordForm.type.value = rec.type;
    recordForm.content.value = rec.type === 'CNAME' ? rec.content.replace(/\.$/, '') : rec.content;
    recordForm.ttl.value = rec.ttl;
    cancelEditBtn.hidden = false;
    recordForm.name.focus();
}

cancelEditBtn.addEventListener('click', () => {
    recordForm.reset();
    recordForm.id.value = '';
    recordForm.ttl.value = 3600;
    cancelEditBtn.hidden = true;
});

recordForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const payload = {
        id: recordForm.id.value || undefined,
        name: recordForm.name.value.trim(),
        type: recordForm.type.value,
        content: recordForm.content.value.trim(),
        ttl: parseInt(recordForm.ttl.value, 10) || 3600,
    };
    try {
        await api('/api/records.php', {
            method: payload.id ? 'PUT' : 'POST',
            body: JSON.stringify(payload),
        });
        toast('Gespeichert');
        recordForm.reset();
        recordForm.id.value = '';
        recordForm.ttl.value = 3600;
        cancelEditBtn.hidden = true;
        loadRecords();
    } catch (err) {
        toast(err.message, true);
    }
});

// --- Settings: zone ---
const zoneForm = document.getElementById('zone-form');

async function loadZone() {
    const data = await api('/api/settings.php');
    zoneForm.zone.value = data.zone;
}

zoneForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!confirm('Zone wirklich ändern? Bestehende Einträge werden automatisch umgehängt.')) return;
    try {
        await api('/api/settings.php', {
            method: 'POST',
            body: JSON.stringify({ zone: zoneForm.zone.value.trim() }),
        });
        toast('Zone aktualisiert');
        loadRecords();
    } catch (err) {
        toast(err.message, true);
    }
});

// --- Settings: upstreams ---
const upstreamForm = document.getElementById('upstream-form');
const upstreamList = document.getElementById('upstream-list');

async function loadUpstreams() {
    const data = await api('/api/upstreams.php');
    upstreamList.innerHTML = '';
    data.upstreams.forEach(addr => {
        const li = document.createElement('li');
        li.innerHTML = `<span>${addr}</span><button class="row-action" data-addr="${addr}">Entfernen</button>`;
        upstreamList.appendChild(li);
    });
    upstreamList.querySelectorAll('button').forEach(b => b.addEventListener('click', async () => {
        try {
            await api('/api/upstreams.php?address=' + encodeURIComponent(b.dataset.addr), { method: 'DELETE' });
            toast('Entfernt');
            loadUpstreams();
        } catch (err) {
            toast(err.message, true);
        }
    }));
}

upstreamForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
        await api('/api/upstreams.php', {
            method: 'POST',
            body: JSON.stringify({ address: upstreamForm.address.value.trim() }),
        });
        upstreamForm.reset();
        toast('Hinzugefügt');
        loadUpstreams();
    } catch (err) {
        toast(err.message, true);
    }
});

// --- Query log ---
const querylogToggle = document.getElementById('querylog-toggle');
const querylogSearch = document.getElementById('querylog-search');
const querylogBody = document.querySelector('#querylog-table tbody');
const querylogPrevBtn = document.getElementById('querylog-prev');
const querylogNextBtn = document.getElementById('querylog-next');
const querylogPageInfo = document.getElementById('querylog-page-info');
let querylogTimer = null;
let querylogPage = 1;
let querylogTotalPages = 1;

async function loadQueryLog() {
    const q = querylogSearch.value.trim();
    const data = await api('/api/querylog.php?page=' + querylogPage + '&page_size=50' + (q ? '&q=' + encodeURIComponent(q) : ''));
    querylogToggle.checked = data.enabled;
    querylogTotalPages = data.total_pages;
    querylogPage = data.page;

    querylogBody.innerHTML = '';
    data.entries.forEach(e => {
        const tr = document.createElement('tr');
        tr.innerHTML = `<td>${e.ts}</td><td>${e.client}</td><td>${e.qname}</td><td>${e.qtype}</td>`;
        querylogBody.appendChild(tr);
    });

    querylogPageInfo.textContent = `Seite ${data.page} von ${data.total_pages} (${data.total} Einträge)`;
    querylogPrevBtn.disabled = data.page <= 1;
    querylogNextBtn.disabled = data.page >= data.total_pages;
}

function startQueryLogRefresh() {
    loadQueryLog();
    stopQueryLogRefresh();
    querylogTimer = setInterval(loadQueryLog, 5000);
}

function stopQueryLogRefresh() {
    if (querylogTimer) {
        clearInterval(querylogTimer);
        querylogTimer = null;
    }
}

querylogPrevBtn.addEventListener('click', () => {
    if (querylogPage > 1) {
        querylogPage--;
        loadQueryLog();
    }
});

querylogNextBtn.addEventListener('click', () => {
    if (querylogPage < querylogTotalPages) {
        querylogPage++;
        loadQueryLog();
    }
});

querylogToggle.addEventListener('change', async () => {
    try {
        await api('/api/querylog.php', {
            method: 'POST',
            body: JSON.stringify({ enabled: querylogToggle.checked }),
        });
        toast(querylogToggle.checked ? 'Logging aktiviert' : 'Logging deaktiviert');
    } catch (err) {
        toast(err.message, true);
        querylogToggle.checked = !querylogToggle.checked;
    }
});

let querylogSearchDebounce = null;
querylogSearch.addEventListener('input', () => {
    clearTimeout(querylogSearchDebounce);
    querylogSearchDebounce = setTimeout(() => {
        querylogPage = 1;
        loadQueryLog();
    }, 300);
});

// --- DHCP reservations ---
const dhcpForm = document.getElementById('dhcp-form');
const dhcpBody = document.querySelector('#dhcp-table tbody');
const dhcpCancelEditBtn = document.getElementById('dhcp-cancel-edit');

async function loadDhcpReservations() {
    const data = await api('/api/dhcp.php');
    dhcpBody.innerHTML = '';
    data.reservations.forEach(r => {
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>${r.mac}</td>
            <td>${r.ip}</td>
            <td>${r.hostname || ''}</td>
            <td>
                <button class="row-action edit" data-id="${r.id}">Bearbeiten</button>
                <button class="row-action" data-id="${r.id}" data-del="1">Löschen</button>
            </td>`;
        dhcpBody.appendChild(tr);
    });
    dhcpBody.querySelectorAll('[data-del]').forEach(b => b.addEventListener('click', onDeleteDhcp));
    dhcpBody.querySelectorAll('.edit').forEach(b => b.addEventListener('click', onEditDhcp));
    window._dhcpReservations = data.reservations;
}

async function onDeleteDhcp(e) {
    const id = e.target.dataset.id;
    if (!confirm('Diese Reservierung wirklich löschen?')) return;
    try {
        await api('/api/dhcp.php?id=' + id, { method: 'DELETE' });
        toast('Reservierung gelöscht');
        loadDhcpReservations();
    } catch (err) {
        toast(err.message, true);
    }
}

function onEditDhcp(e) {
    const id = e.target.dataset.id;
    const r = window._dhcpReservations.find(x => String(x.id) === String(id));
    if (!r) return;
    dhcpForm.id.value = r.id;
    dhcpForm.mac.value = r.mac;
    dhcpForm.ip.value = r.ip;
    dhcpForm.hostname.value = r.hostname || '';
    dhcpCancelEditBtn.hidden = false;
    dhcpForm.mac.focus();
}

dhcpCancelEditBtn.addEventListener('click', () => {
    dhcpForm.reset();
    dhcpForm.id.value = '';
    dhcpCancelEditBtn.hidden = true;
});

dhcpForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const payload = {
        id: dhcpForm.id.value || undefined,
        mac: dhcpForm.mac.value.trim(),
        ip: dhcpForm.ip.value.trim(),
        hostname: dhcpForm.hostname.value.trim(),
    };
    try {
        await api('/api/dhcp.php', {
            method: payload.id ? 'PUT' : 'POST',
            body: JSON.stringify(payload),
        });
        toast('Gespeichert');
        dhcpForm.reset();
        dhcpForm.id.value = '';
        dhcpCancelEditBtn.hidden = true;
        loadDhcpReservations();
    } catch (err) {
        toast(err.message, true);
    }
});

loadRecords();
loadZone();
loadUpstreams();
