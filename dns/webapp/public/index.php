<?php
require_once __DIR__ . '/../src/lib/Auth.php';
Auth::requireLogin();
?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Home DNS</title>
    <link rel="stylesheet" href="/assets/style.css">
</head>
<body>
    <header class="topbar">
        <h1>Home DNS</h1>
        <nav>
            <button class="tab-btn active" data-tab="records">DNS-Einträge</button>
            <button class="tab-btn" data-tab="devices">Geräte</button>
            <button class="tab-btn" data-tab="dhcp">DHCP-Reservierungen</button>
            <button class="tab-btn" data-tab="querylog">Query-Log</button>
            <button class="tab-btn" data-tab="settings">Einstellungen</button>
        </nav>
        <a href="/logout.php" class="logout">Abmelden</a>
    </header>

    <main>
        <section id="tab-records" class="tab-panel active">
            <h2>DNS-Einträge (A / CNAME)</h2>
            <p class="zone-hint">Zone: <strong id="zone-name-display">...</strong></p>
            <form id="record-form" class="inline-form">
                <input type="hidden" name="id" value="">
                <input type="text" name="name" placeholder="Hostname (z.B. printer)" required>
                <select name="type">
                    <option value="A">A</option>
                    <option value="CNAME">CNAME</option>
                </select>
                <input type="text" name="content" placeholder="IP-Adresse oder Ziel-Host" required>
                <input type="number" name="ttl" placeholder="TTL" value="3600" min="30">
                <button type="submit">Speichern</button>
                <button type="button" id="record-cancel-edit" hidden>Abbrechen</button>
            </form>
            <table id="records-table">
                <thead>
                    <tr><th>Name</th><th>Typ</th><th>Ziel</th><th>TTL</th><th>Quelle</th><th></th></tr>
                </thead>
                <tbody></tbody>
            </table>
        </section>

        <section id="tab-devices" class="tab-panel">
            <h2>Automatisch registrierte Geräte</h2>
            <p class="hint">Geräte, die per DHCP eine Adresse beziehen, werden hier automatisch mit ihrem Hostnamen eingetragen.</p>
            <table id="devices-table">
                <thead>
                    <tr><th>Name</th><th>IP</th><th>MAC</th><th></th></tr>
                </thead>
                <tbody></tbody>
            </table>
        </section>

        <section id="tab-dhcp" class="tab-panel">
            <h2>DHCP-Reservierungen</h2>
            <p class="hint">Geräte mit einer Reservierung bekommen vom DHCP-Server immer dieselbe IP-Adresse zugewiesen.</p>
            <form id="dhcp-form" class="inline-form">
                <input type="hidden" name="id" value="">
                <input type="text" name="mac" placeholder="MAC-Adresse (aa:bb:cc:dd:ee:ff)" required>
                <input type="text" name="ip" placeholder="IP-Adresse" required>
                <input type="text" name="hostname" placeholder="Hostname (optional)">
                <button type="submit">Speichern</button>
                <button type="button" id="dhcp-cancel-edit" hidden>Abbrechen</button>
            </form>
            <table id="dhcp-table">
                <thead>
                    <tr><th>MAC</th><th>IP</th><th>Hostname</th><th></th></tr>
                </thead>
                <tbody></tbody>
            </table>
        </section>

        <section id="tab-querylog" class="tab-panel">
            <h2>DNS-Anfragen</h2>
            <label class="switch-label">
                <input type="checkbox" id="querylog-toggle">
                Anfragen protokollieren
            </label>
            <p class="hint">Bei aktiviertem Logging werden alle eingehenden DNS-Anfragen (Client, Hostname, Typ) für 7 Tage gespeichert.</p>
            <input type="text" id="querylog-search" placeholder="Filter: Hostname oder Client-IP">
            <table id="querylog-table">
                <thead>
                    <tr><th>Zeit</th><th>Client</th><th>Hostname</th><th>Typ</th></tr>
                </thead>
                <tbody></tbody>
            </table>
            <div class="pagination">
                <button type="button" id="querylog-prev">&laquo; Zurück</button>
                <span id="querylog-page-info"></span>
                <button type="button" id="querylog-next">Weiter &raquo;</button>
            </div>
        </section>

        <section id="tab-settings" class="tab-panel">
            <h2>Lokale Zone</h2>
            <form id="zone-form" class="inline-form">
                <input type="text" name="zone" placeholder="z.B. home.lan" required>
                <button type="submit">Zone speichern</button>
            </form>
            <p class="hint">Achtung: Beim Ändern der Zone werden alle bestehenden Einträge automatisch auf den neuen Namen umgehängt.</p>

            <h2>Upstream-DNS-Server</h2>
            <p class="hint">Diese Server werden für alle Anfragen außerhalb der lokalen Zone verwendet. Beliebig viele möglich.</p>
            <form id="upstream-form" class="inline-form">
                <input type="text" name="address" placeholder="z.B. 1.1.1.1" required>
                <button type="submit">Hinzufügen</button>
            </form>
            <ul id="upstream-list"></ul>
        </section>
    </main>

    <div id="toast"></div>

    <script src="/assets/app.js"></script>
</body>
</html>
