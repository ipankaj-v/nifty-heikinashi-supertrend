<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NIFTY Paper Desk</title>
    <style>
        :root{font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:#14251f;background:#f3f6f4;font-synthesis:none;text-rendering:optimizeLegibility}
        *{box-sizing:border-box}body{margin:0;min-width:320px}.shell{max-width:1440px;margin:auto;padding:28px 34px 52px}
        .topbar,.brand,.top-actions,.section-head,.status-line,.trade-top{display:flex;align-items:center;justify-content:space-between;gap:18px}
        .brand{justify-content:flex-start}.mark{display:grid;place-items:center;width:42px;height:42px;background:#123d32;color:#fff;border-radius:13px;font-weight:800;letter-spacing:-1px}
        .brand-name{font-weight:750;letter-spacing:-.4px}.brand-sub{display:block;color:#788780;font-size:12px;margin-top:3px}
        .paper-tag,.status-pill,.chip{border-radius:999px;padding:8px 12px;font-size:12px;font-weight:700;letter-spacing:.02em}
        .paper-tag{color:#176348;background:#e4f4eb}.status-pill{display:inline-flex;align-items:center;gap:7px;background:#fff;color:#5d6e65;border:1px solid #e6ece8}.dot{width:7px;height:7px;border-radius:50%;background:#c98c2c}.dot.ok{background:#23966a}
        button{font:inherit;border:0;cursor:pointer}.primary{background:#176348;color:#fff;padding:11px 16px;border-radius:10px;font-weight:700;box-shadow:0 6px 14px #17634824}.primary:hover{background:#124d38}.primary:disabled{opacity:.5;cursor:not-allowed}
        .sound-toggle{background:#fff;color:#315348;border:1px solid #dce7e1;border-radius:999px;padding:8px 12px;font-size:12px;font-weight:700}.sound-toggle[aria-pressed=true]{background:#e4f4eb;color:#176348}.sound-toggle:disabled{opacity:.55;cursor:not-allowed}
        .intro{display:flex;justify-content:space-between;align-items:flex-end;margin:42px 0 23px}.eyebrow{font-size:11px;color:#74847b;text-transform:uppercase;letter-spacing:.14em;font-weight:750}.intro h1{font-size:32px;letter-spacing:-1.3px;margin:9px 0 8px}.intro p{margin:0;color:#6b7972;font-size:14px}
        .status-line{justify-content:flex-start;color:#718078;font-size:12px;margin-bottom:20px}
        .dashboard-tabs{display:flex;gap:8px;margin:24px 0 10px;border-bottom:1px solid #dfe7e2}.dashboard-tab{padding:12px 16px;background:transparent;color:#68776f;border-bottom:3px solid transparent;font-size:13px;font-weight:700}.dashboard-tab[aria-selected=true]{color:#176348;border-color:#176348}
        .setup{border:1px solid #f1d59d;background:#fff9eb;border-radius:14px;padding:17px 19px;margin-bottom:20px;color:#604a20}.setup strong{display:block;margin-bottom:6px}.setup p{margin:0 0 10px;color:#79653b;font-size:13px;line-height:1.55}.setup code{font-size:12px;background:#f7ecd1;padding:2px 5px;border-radius:4px}.setup ul{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:5px;margin:10px 0 0;padding-left:18px;font:12px ui-monospace,monospace}
        .metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:16px}.card{background:#fff;border:1px solid #e7ece9;border-radius:15px;padding:19px 20px;box-shadow:0 4px 16px #17332805}.metric-label{color:#718078;font-size:12px;font-weight:650}.metric-value{font-size:23px;font-weight:760;letter-spacing:-.7px;margin:12px 0 6px;overflow-wrap:anywhere}.metric-note{font-size:12px;color:#88958e}.positive{color:#16744f}.negative{color:#bf514d}.muted{color:#849189}
        .columns{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(310px,.8fr);gap:16px;margin-bottom:16px}.section-head{margin-bottom:16px}.section-head h2{font-size:15px;margin:0;letter-spacing:-.2px}.section-head span{font-size:11px;color:#8a968f}
        .position-empty{border:1px dashed #dfe7e2;border-radius:11px;padding:23px;text-align:center;color:#87938c;font-size:13px}
        .position{display:flex;justify-content:space-between;align-items:center;gap:16px;background:#f6faf7;border-radius:11px;padding:15px}.position-symbol{font-weight:750;font-size:16px}.position-detail{color:#77867d;font-size:12px;margin-top:6px;line-height:1.6}.chip{padding:5px 8px;color:#196547;background:#e3f3ea}
        .position-list{display:grid;gap:10px}.strategy-status{display:grid;gap:12px}.strategy-sides{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.strategy-side{background:#f6faf7;border-radius:11px;padding:15px}.strategy-side strong{display:block;margin-bottom:6px}.strategy-side span{font-size:12px;color:#77867d}
        .table-wrap{overflow:auto}table{width:100%;border-collapse:collapse;white-space:nowrap}th{text-align:left;color:#89968f;font-size:10px;text-transform:uppercase;letter-spacing:.09em;font-weight:700;padding:0 10px 11px}td{padding:12px 10px;border-top:1px solid #eef2ef;font-size:12px;color:#405149}td:first-child,th:first-child{padding-left:0}.empty-row{text-align:center;color:#8a968f;padding:24px 8px;font-size:13px}
        .bottom-note{color:#8a968f;font-size:11px;text-align:center;margin-top:22px}.toast{position:fixed;right:24px;bottom:24px;max-width:min(420px,calc(100vw - 32px));background:#18392e;color:white;border-radius:12px;padding:14px 17px;box-shadow:0 12px 35px #0e29234d;font-size:13px;opacity:0;transform:translateY(12px);transition:.2s;pointer-events:none;z-index:5}.toast.show{opacity:1;transform:translateY(0)}.toast.error{background:#833c38}
        /* Signal monitor */
        .monitor-bar{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px}
        .monitor-btn{padding:10px 20px;border-radius:10px;font-size:13px;font-weight:700;border:0;cursor:pointer;transition:.15s}
        .monitor-btn.off{background:#fff;color:#315348;border:1px solid #dce7e1}
        .monitor-btn.on{background:#176348;color:#fff;box-shadow:0 4px 12px #17634830}
        .monitor-btn:disabled{opacity:.5;cursor:not-allowed}
        .signal-banner{border-radius:12px;padding:16px 20px;margin-bottom:14px;display:none;animation:banner-pop .25s ease}
        .signal-banner.entry{display:flex;align-items:center;gap:14px;background:#fff3cd;border:2px solid #e6a817}
        .signal-banner.exit{display:flex;align-items:center;gap:14px;background:#d4edda;border:2px solid #28a745}
        .signal-banner.waiting{display:flex;align-items:center;gap:14px;background:#e8f4fd;border:2px solid #2196f3}
        @keyframes banner-pop{from{transform:scale(.97);opacity:0}to{transform:scale(1);opacity:1}}
        .signal-icon{font-size:28px;line-height:1}
        .signal-title{font-size:15px;font-weight:750;letter-spacing:-.3px}
        .signal-detail{font-size:12px;color:#5a6a62;margin-top:4px;line-height:1.5}
        .dir-badges{display:flex;gap:10px;margin-bottom:14px}
        .dir-badge{flex:1;border-radius:11px;padding:14px 16px;text-align:center;border:2px solid transparent}
        .dir-badge.green{background:#e4f4eb;border-color:#23966a}.dir-badge.red{background:#fdf0ef;border-color:#bf514d}.dir-badge.muted-bg{background:#f4f7f5;border-color:#dfe7e2}
        .dir-badge-label{font-size:11px;color:#74847b;font-weight:700;text-transform:uppercase;letter-spacing:.1em}
        .dir-badge-dir{font-size:20px;font-weight:800;margin:6px 0 2px}
        .dir-badge-price{font-size:12px;color:#77867d}
        .signal-log{max-height:220px;overflow-y:auto;display:grid;gap:6px}
        .signal-log-row{display:flex;align-items:center;gap:10px;background:#f6faf7;border-radius:8px;padding:9px 12px;font-size:12px}
        .signal-log-row.entry-log{background:#fffbf0;border-left:3px solid #e6a817}
        .signal-log-row.exit-log{background:#f0fff4;border-left:3px solid #28a745}
        .signal-log-row.waiting-log{background:#f0f7ff;border-left:3px solid #2196f3}
        .log-time{color:#77867d;min-width:70px;font-size:11px}
        .log-type{font-weight:700;min-width:52px}
        .log-desc{color:#405149;flex:1}
        @media(max-width:900px){.metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.columns{grid-template-columns:1fr}}
        @media(max-width:560px){.shell{padding:18px 15px 34px}.topbar{align-items:flex-start}.top-actions{gap:8px;align-items:flex-end;flex-direction:column}.intro{margin-top:32px;align-items:flex-start;gap:15px;flex-direction:column}.intro h1{font-size:28px}.metrics{gap:9px}.card{padding:15px}.metric-value{font-size:19px}.setup ul,.strategy-sides{grid-template-columns:1fr}.dashboard-tabs{gap:0}.dashboard-tab{flex:1;padding:11px 6px;font-size:11px}}
    </style>
</head>
<body>
<div class="shell">
    <header class="topbar">
        <div class="brand">
            <div class="mark">N</div>
            <div><span class="brand-name">NIFTY Paper Desk</span><span class="brand-sub">Heikin Ashi · Supertrend</span></div>
        </div>
        <div class="top-actions">
            <span class="paper-tag">PAPER MODE · NO LIVE ORDERS</span>
            <span class="status-pill"><span id="status-dot" class="dot {{ $isConfigured ? 'ok' : '' }}"></span><span id="connection-status">{{ $isConfigured ? 'Angel One configured' : 'Setup required' }}</span></span>
            <button id="flip-sound-toggle" class="sound-toggle" type="button" aria-pressed="false" disabled>Enable flip sound</button>
        </div>
    </header>

    <main>
        <div class="status-line"><span id="stream-message">Waiting for the WebSocket worker.</span></div>

        @unless ($isConfigured)
            <section class="setup">
                <strong>Connect Angel One SmartAPI</strong>
                <p>Add your SmartAPI values to the server-side <code>.env</code> file, then restart Laravel. Do not paste credentials into this page or commit them. Start the market feed from a terminal with <code>php artisan angelone:stream</code> and keep that process running.</p>
                <ul>
                    <li>ANGELONE_API_KEY</li>
                    <li>ANGELONE_CLIENT_CODE</li>
                    <li>ANGELONE_PIN</li>
                    <li>ANGELONE_TOTP_SECRET</li>
                    <li>ANGELONE_CLIENT_LOCAL_IP</li>
                    <li>ANGELONE_CLIENT_PUBLIC_IP</li>
                    <li>ANGELONE_MAC_ADDRESS</li>
                    <li>ANGELONE_PAPER_LOTS (defaults to 1)</li>
                </ul>
            </section>
        @endunless

        <div class="dashboard-tabs" role="tablist" aria-label="Strategy dashboards">
            <button id="heikin-tab" class="dashboard-tab" type="button" role="tab" aria-selected="true" aria-controls="heikin-dashboard">5-minute Heikin Ashi</button>
            <button id="options-tab" class="dashboard-tab" type="button" role="tab" aria-selected="false" aria-controls="options-dashboard" tabindex="-1">1-minute ATM options</button>
        </div>

        <section id="heikin-dashboard" role="tabpanel" aria-labelledby="heikin-tab">
            <div class="intro">
                <div>
                    <div class="eyebrow">Strategy monitor</div>
                    <h1>5-minute Heikin Ashi Supertrend</h1>
                    <p>NIFTY futures · ATR {{ $settings['atrPeriod'] }} · multiplier {{ $settings['multiplier'] }}</p>
                </div>
                <span class="paper-tag">Live feed · 5-minute candles</span>
            </div>

            <section class="metrics">
                <article class="card"><div id="future-label" class="metric-label">NIFTY futures LTP</div><div id="future-price" class="metric-value">—</div><div id="future-symbol" class="metric-note">Waiting for market data</div></article>
                <article class="card"><div class="metric-label">Supertrend direction</div><div id="trend" class="metric-value">—</div><div class="metric-note">Heikin Ashi · ATR {{ $settings['atrPeriod'] }} · multiplier {{ $settings['multiplier'] }}</div></article>
                <article class="card"><div class="metric-label">Supertrend value</div><div id="supertrend-price" class="metric-value">—</div><div id="supertrend-note" class="metric-note">Last closed candle</div></article>
                <article class="card">                <div class="metric-label">Last closed futures candle</div><div id="reference-price" class="metric-value">—</div><div id="reference-note" class="metric-note">Based on the latest closed 5-minute candle</div></article>
                <article class="card"><div class="metric-label">Realized paper P&amp;L</div><div id="realized-pnl-heikin" class="metric-value">₹0.00</div><div class="metric-note">5-minute strategy · closed positions only</div></article>
            </section>

            <div class="status-line"><span id="last-scan"></span></div>

            <section class="columns">
                <article class="card">
                    <div class="section-head"><h2>Open 5-minute paper position</h2><span>Exit and reverse on opposite Supertrend flip</span></div>
                    <div id="heikin-open-position" class="position-empty">No open paper position.</div>
                </article>
                <article class="card">
                    <div class="section-head"><h2>5-minute strategy rules</h2><span>Current settings</span></div>
                    <div class="position">
                        <div><div class="position-symbol">Closed 5-minute Supertrend flip → sell monthly ATM</div><div class="position-detail">Green to red: sell CE · red to green: sell PE · reverse on the next opposite flip<br>{{ $settings['paperLots'] }} lot(s) · paper-only</div></div>
                        <span class="chip">PAPER</span>
                    </div>
                    <div class="position-detail" style="padding:12px 3px 0">Enter on the first futures tick after a closed flip. The opposite closed flip exits the current option and opens the other side. New entries use next month’s expiry during the final five NSE trading sessions; weekends and listed NSE holidays are excluded. At 3:25 pm on expiry day, an open position rolls to next month’s ATM contract on the same side.</div>
                </article>
            </section>

            <section class="card" style="margin-bottom:16px">
                <div class="section-head"><h2>Recent 5-minute signal alerts</h2><span>Latest 20 · newest first</span></div>
                <div class="table-wrap"><table><thead><tr><th>Entry time</th><th>Flip</th><th>Flip close</th><th>NIFTY entry</th><th>Paper action</th><th>Option LTP</th></tr></thead><tbody id="alerts-body"><tr><td class="empty-row" colspan="6">No entry alerts yet.</td></tr></tbody></table></div>
            </section>

            <section class="card">
                <div class="section-head"><h2>5-minute paper-trade history</h2><span>Latest 20 positions</span></div>
                <div class="table-wrap"><table><thead><tr><th>Entry time</th><th>Contract</th><th>Qty</th><th>Entry premium</th><th>Exit premium</th><th>NIFTY entry</th><th>NIFTY exit</th><th>Realized P&amp;L</th><th>Status</th></tr></thead><tbody id="heikin-trades-body"><tr><td class="empty-row" colspan="9">No paper trades yet.</td></tr></tbody></table></div>
            </section>
        </section>

        <section id="options-dashboard" role="tabpanel" aria-labelledby="options-tab" hidden>
            <div class="intro">
                <div>
                    <div class="eyebrow">Strategy monitor</div>
                    <h1>1-minute ATM CE/PE Supertrend</h1>
                    <p>Regular OHLC option candles · ATR {{ $settings['atrPeriod'] }} · multiplier {{ $settings['multiplier'] }}</p>
                </div>
                <span class="paper-tag">Live feed · 1-minute ATM option candles</span>
            </div>

            <section class="metrics">
                <article class="card"><div class="metric-label">NIFTY spot LTP · ATM reference</div><div id="option-spot-price" class="metric-value">—</div><div id="option-spot-symbol" class="metric-note">Waiting for NIFTY spot data</div></article>
                <article class="card"><div class="metric-label">ATM CE · <span id="atm-ce-contract">Waiting for ATM</span></div><div id="atm-ce-price" class="metric-value">—</div><div id="atm-ce-note" class="metric-note">Waiting for option tick</div></article>
                <article class="card"><div class="metric-label">ATM PE · <span id="atm-pe-contract">Waiting for ATM</span></div><div id="atm-pe-price" class="metric-value">—</div><div id="atm-pe-note" class="metric-note">Waiting for option tick</div></article>
                <article class="card"><div class="metric-label">Realized paper P&amp;L</div><div id="realized-pnl-options" class="metric-value">₹0.00</div><div class="metric-note">1-minute strategy · closed positions only</div></article>
            </section>

            <section class="card" style="margin-bottom:16px">
                <div class="section-head">
                    <h2>⚡ Live Signal Monitor</h2>
                    <span>1-minute ATM CE/PE · Supertrend 10,3 entry & exit alerts</span>
                </div>
                <div class="monitor-bar">
                    <button id="monitor-toggle" class="monitor-btn off" type="button" disabled>Start Monitoring</button>
                    <span id="monitor-status-text" style="font-size:12px;color:#77867d">Enable monitoring to receive entry and exit alerts.</span>
                </div>
                <div id="monitor-signal-banner" class="signal-banner"></div>
                <div class="dir-badges">
                    <div id="monitor-ce-badge" class="dir-badge muted-bg">
                        <div class="dir-badge-label">ATM CE</div>
                        <div id="monitor-ce-dir" class="dir-badge-dir muted">—</div>
                        <div id="monitor-ce-price" class="dir-badge-price">Supertrend —</div>
                    </div>
                    <div id="monitor-pe-badge" class="dir-badge muted-bg">
                        <div class="dir-badge-label">ATM PE</div>
                        <div id="monitor-pe-dir" class="dir-badge-dir muted">—</div>
                        <div id="monitor-pe-price" class="dir-badge-price">Supertrend —</div>
                    </div>
                </div>
                <div class="section-head" style="margin-bottom:10px"><h2 style="font-size:13px">Signal log</h2><span id="monitor-log-count">No signals yet</span></div>
                <div id="monitor-signal-log" class="signal-log">
                    <div style="text-align:center;color:#8a968f;font-size:13px;padding:14px 0">Start monitoring to see live entry and exit signals.</div>
                </div>
            </section>

            <section class="card" style="margin-bottom:16px">
                <div class="section-head"><h2>ATM option Supertrend status</h2><span>Current strike and closed-candle direction</span></div>
                <div id="option-strategy-status" class="strategy-status">
                    <div class="position-empty">Waiting for the current ATM CE and PE contracts.</div>
                </div>
                <div id="option-strategy-rule" class="position-detail" style="padding:12px 3px 0">Entry: option Supertrend flips green to red, the opposite option is green, and the red option closes below the previous candle low. Exit: the held option flips red to green on a closed 1-minute candle.</div>
            </section>

            <section class="columns">
                <article class="card">
                    <div class="section-head"><h2>Open 1-minute paper position</h2><span>Managed independently</span></div>
                    <div id="options-open-position" class="position-empty">No open paper position.</div>
                </article>
                <article class="card">
                    <div class="section-head"><h2>1-minute strategy rules</h2><span>Current ATM options · weekly expiry</span></div>
                    <div class="position">
                        <div><div class="position-symbol">Green → red flip → prior-low close → short ATM</div><div class="position-detail">The opposite ATM option must be green. Entry is confirmed by a red option candle closing below the previous candle low.<br><span id="option-lot-summary">{{ $settings['paperLots'] }} lot(s) · 65 qty per lot</span> · paper-only</div></div>
                        <span class="chip">PAPER</span>
                    </div>
                    <div class="position-detail" style="padding:12px 3px 0">Exit when the held option flips red to green on a closed 1-minute candle. The 9:15 candle is confirmed at 9:16. No new entries after 14:35 IST · all open positions are force-closed at 15:20 IST. Prior-session candles are reused so the Supertrend can be ready near the open; if history is unavailable, entries wait until the required candle history is available.</div>
                </article>
            </section>

            <section class="card">
                <div class="section-head"><h2>1-minute paper-trade history</h2><span>Latest 20 positions</span></div>
                <div class="table-wrap"><table><thead><tr><th>Entry time</th><th>Contract</th><th>Qty</th><th>Entry premium</th><th>Exit premium</th><th>NIFTY spot entry</th><th>NIFTY spot exit</th><th>Realized P&amp;L</th><th>Status</th></tr></thead><tbody id="options-trades-body"><tr><td class="empty-row" colspan="9">No paper trades yet.</td></tr></tbody></table></div>
            </section>
        </section>

        <p class="bottom-note">Market-data powered by Angel One SmartAPI. This app records simulated positions only and never submits orders.</p>
    </main>
</div>
<div id="toast" class="toast" role="status" aria-live="polite"></div>
<script>
    const currency = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', minimumFractionDigits: 2 });
    const dateTime = new Intl.DateTimeFormat('en-IN', { dateStyle: 'medium', timeStyle: 'short' });
    const tickDateTime = new Intl.DateTimeFormat('en-IN', { dateStyle: 'medium', timeStyle: 'medium' });
    let knownAlertIds = new Set();
    let knownFlipEventIds = new Set();
    let flipSoundEnabled = false;
    let flipAudioContext = null;
    let toastTimer;
    let activeDashboard = 'heikin';

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (character) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
        })[character]);
    }

    function money(value) {
        return value === null || value === undefined ? '—' : currency.format(Number(value));
    }

    function time(value) {
        return value ? dateTime.format(new Date(value)) : '—';
    }

    function tickTime(value) {
        return value ? tickDateTime.format(new Date(value)) : '—';
    }

    function showToast(message, isError = false) {
        const toast = document.getElementById('toast');
        toast.textContent = message;
        toast.classList.toggle('error', isError);
        toast.classList.add('show');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => toast.classList.remove('show'), 4200);
    }

    const dashboardTabs = [
        {
            name: 'heikin',
            button: document.getElementById('heikin-tab'),
            panel: document.getElementById('heikin-dashboard'),
        },
        {
            name: 'options',
            button: document.getElementById('options-tab'),
            panel: document.getElementById('options-dashboard'),
        },
    ];

    function selectDashboard(name) {
        activeDashboard = name;

        for (const tab of dashboardTabs) {
            const isSelected = tab.name === name;
            tab.button.setAttribute('aria-selected', String(isSelected));
            tab.button.tabIndex = isSelected ? 0 : -1;
            tab.panel.hidden = !isSelected;
        }
    }

    dashboardTabs.forEach((tab, index) => {
        tab.button.addEventListener('click', () => selectDashboard(tab.name));
        tab.button.addEventListener('keydown', (event) => {
            if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;

            event.preventDefault();
            const nextIndex = event.key === 'ArrowRight'
                ? (index + 1) % dashboardTabs.length
                : (index - 1 + dashboardTabs.length) % dashboardTabs.length;
            const nextTab = dashboardTabs[nextIndex];
            selectDashboard(nextTab.name);
            nextTab.button.focus();
        });
    });

    function updatePnl(elementId, value) {
        const pnl = Number(value || 0);
        const element = document.getElementById(elementId);
        element.textContent = money(pnl);
        element.className = 'metric-value ' + (pnl > 0 ? 'positive' : pnl < 0 ? 'negative' : '');
    }

    function renderOpenPositions(elementId, positions) {
        const element = document.getElementById(elementId);
        element.className = positions.length ? 'position-list' : 'position-empty';
        element.innerHTML = positions.length
            ? positions.map((position) => {
                const strategyName = position.strategy === 'atm_options_1m' ? '1-minute ATM Supertrend' : '5-minute futures Supertrend';
                const exitDetail = position.strategy === 'atm_options_1m'
                    ? 'Exit on held option red-to-green flip'
                    : 'Exit and reverse on opposite futures Supertrend flip';

                return `<div class="position"><div><div class="position-symbol">${escapeHtml(position.symbol)} <span class="chip">SELL ${escapeHtml(position.direction)}</span></div><div class="position-detail">${escapeHtml(strategyName)} · ${Number(position.quantity).toLocaleString('en-IN')} qty · ${escapeHtml(position.expiry)} expiry · ${escapeHtml(position.strike)} strike<br>Opened ${escapeHtml(time(position.entry_time || position.signal_time))} · ${escapeHtml(exitDetail)}</div></div><div style="text-align:right"><strong>${escapeHtml(money(position.entry_price))}</strong><div class="position-detail">entry premium</div></div></div>`;
            }).join('')
            : 'No open paper position.';
    }

    function renderTradeHistory(elementId, trades) {
        document.getElementById(elementId).innerHTML = trades.length
            ? trades.map((trade) => `<tr><td>${escapeHtml(time(trade.entry_time || trade.signal_time))}</td><td>${escapeHtml(trade.symbol)}</td><td>${Number(trade.quantity).toLocaleString('en-IN')}</td><td>${escapeHtml(money(trade.entry_price))}</td><td>${escapeHtml(money(trade.exit_price))}</td><td>${escapeHtml(money(trade.entry_futures_price))}</td><td>${escapeHtml(money(trade.exit_futures_price))}</td><td class="${Number(trade.realized_pnl || 0) >= 0 ? 'positive' : 'negative'}">${escapeHtml(money(trade.realized_pnl))}</td><td>${escapeHtml(trade.status.toUpperCase())}</td></tr>`).join('')
            : '<tr><td class="empty-row" colspan="9">No paper trades yet.</td></tr>';
    }

    function playFlipSound() {
        if (!flipSoundEnabled || !flipAudioContext) return;

        const startAt = flipAudioContext.currentTime;
        [880, 660].forEach((frequency, index) => {
            const oscillator = flipAudioContext.createOscillator();
            const gain = flipAudioContext.createGain();
            const noteStart = startAt + index * 0.18;

            oscillator.type = 'sine';
            oscillator.frequency.setValueAtTime(frequency, noteStart);
            gain.gain.setValueAtTime(0.001, noteStart);
            gain.gain.exponentialRampToValueAtTime(0.16, noteStart + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.001, noteStart + 0.14);
            oscillator.connect(gain);
            gain.connect(flipAudioContext.destination);
            oscillator.start(noteStart);
            oscillator.stop(noteStart + 0.15);
        });
    }

    function renderDashboard(data) {
        const dot = document.getElementById('status-dot');
        const stream = data.stream_status;
        const optionStrategy = data.option_strategy;
        const soundButton = document.getElementById('flip-sound-toggle');
        soundButton.disabled = false;
        const snapshot = data.snapshot;
        const pendingEntry = stream?.pending_entry;
        const hasAtmSupport = Boolean(stream && Object.prototype.hasOwnProperty.call(stream, 'atm_strike'));
        const hasNiftySpotSupport = Boolean(stream && Object.prototype.hasOwnProperty.call(stream, 'spot_token'));
        const hasSupertrendValue = snapshot?.supertrend_price !== null
            && snapshot?.supertrend_price !== undefined
            && Number.isFinite(Number(snapshot.supertrend_price));
        const heartbeatIsRecent = stream?.heartbeat_at
            && Date.now() - new Date(stream.heartbeat_at).getTime() < 45000;
        const tickIsRecent = stream?.last_tick_at
            && Date.now() - new Date(stream.last_tick_at).getTime() < 90000;
        const hasLivePrice = Boolean(tickIsRecent && stream?.live_price !== null && stream?.live_price !== undefined);
        const hasNiftySpotPrice = stream?.live_spot_price !== null && stream?.live_spot_price !== undefined;
        const spotFeedUnavailable = Boolean(tickIsRecent && !hasNiftySpotPrice);
        const workerNeedsRestart = Boolean(data.configured
            && stream?.heartbeat_at
            && (!hasAtmSupport || !hasNiftySpotSupport || spotFeedUnavailable));
        const isConnected = Boolean(data.configured && heartbeatIsRecent && !['reconnecting', 'error', 'stopped'].includes(stream.state));
        document.getElementById('connection-status').textContent = !data.configured
            ? 'Setup required'
            : isConnected
                ? 'WebSocket connected'
                : 'Stream worker stopped';
        dot.classList.toggle('ok', isConnected);

        const minimumCandles = {{ (int) $settings['atrPeriod'] + 2 }};
        const streamMessage = !data.configured
            ? 'Add Angel One settings to the server .env file.'
            : !heartbeatIsRecent
                ? 'Start one worker with php artisan angelone:stream.'
                : stream.state === 'reconnecting'
                    ? 'WebSocket disconnected; the worker is retrying.'
                    : stream.state === 'stopped'
                        ? 'Restart the stream worker for the new market session.'
                    : stream.state === 'error'
                        ? 'Candle processing failed; check the Laravel log.'
                        : workerNeedsRestart
                            ? 'This worker predates the NIFTY spot ATM reference. Stop it with Ctrl+C and rerun php artisan angelone:stream.'
                        : !tickIsRecent
                            ? 'WebSocket connected; waiting for NIFTY futures ticks.'
                        : pendingEntry
                            ? `${pendingEntry.direction} flip · next NIFTY tick sells monthly ${pendingEntry.option_type}.`
                        : stream.state === 'warming_up'
                            ? stream.history_gap_pending
                                ? `WebSocket live · candle-history gap; 5-minute signals paused until backfill retry at ${tickTime(stream.history_retry_at)}.`
                                : stream.history_retry_at
                                ? `WebSocket live · historical backfill retry at ${tickTime(stream.history_retry_at)}; warming up ${stream.candle_count || 0}/${minimumCandles} closed candles.`
                                : `WebSocket live · warming up ${stream.candle_count || 0}/${minimumCandles} closed candles.`
                            : `WebSocket live · ${stream.candle_count || 0} closed candles ready.`;
        document.getElementById('stream-message').textContent = activeDashboard === 'options'
            ? !data.configured
                ? 'Add Angel One settings to the server .env file.'
                : !heartbeatIsRecent
                    ? 'Start one worker with php artisan angelone:stream.'
                    : stream?.state === 'reconnecting'
                        ? 'WebSocket disconnected; the worker is retrying.'
                        : stream?.state === 'stopped'
                            ? 'Restart the stream worker for the new market session.'
                            : stream?.state === 'error'
                                ? 'Option candle processing failed; check the Laravel log.'
                                : workerNeedsRestart
                                    ? 'This worker predates NIFTY spot ATM selection. Restart php artisan angelone:stream.'
                                : optionStrategy
                                    ? `WebSocket live · ATM ${optionStrategy.atm_strike || ''} · CE ${optionStrategy.ce.candle_count}/${optionStrategy.minimum_candles}, PE ${optionStrategy.pe.candle_count}/${optionStrategy.minimum_candles} closed candles.`
                                    : 'WebSocket live · waiting for ATM CE/PE 1-minute candles.'
            : streamMessage;

        document.getElementById('future-label').textContent = hasLivePrice ? 'NIFTY futures LTP' : 'Last NIFTY futures close';
        document.getElementById('future-price').textContent = hasLivePrice
            ? money(stream.live_price)
            : snapshot
                ? money(snapshot.futures_price)
                : '—';
        document.getElementById('future-symbol').textContent = hasLivePrice
            ? `${stream.future_symbol} · tick ${tickTime(stream.last_tick_at)}`
            : snapshot
                ? `${snapshot.futures_symbol} · closed candle`
                : 'Waiting for market data';
        document.getElementById('option-spot-price').textContent = hasNiftySpotPrice
            ? money(stream.live_spot_price)
            : '—';
        document.getElementById('option-spot-symbol').textContent = hasNiftySpotPrice
            ? `${stream.spot_symbol || 'NIFTY spot'} · tick ${tickTime(stream.last_spot_tick_at)}`
            : workerNeedsRestart
                ? 'No NIFTY spot ticks received · restart the stream worker'
                : 'Waiting for NIFTY spot tick';
        const trend = document.getElementById('trend');
        trend.textContent = snapshot
            ? snapshot.direction.toUpperCase()
            : stream?.state === 'warming_up'
                ? 'WARMING UP'
                : '—';
        trend.className = 'metric-value ' + (snapshot?.direction === 'bullish' ? 'positive' : snapshot?.direction === 'bearish' ? 'negative' : '');
        document.getElementById('supertrend-price').textContent = hasSupertrendValue ? money(snapshot.supertrend_price) : '—';
        document.getElementById('supertrend-note').textContent = hasSupertrendValue
            ? `Last closed Heikin Ashi candle · opened ${tickTime(snapshot.candle_time)}`
            : workerNeedsRestart
                ? 'Restart stream worker to enable this value'
                : 'Available after the next closed candle';
        document.getElementById('reference-price').textContent = snapshot ? money(snapshot.futures_price) : '—';
        document.getElementById('reference-note').textContent = snapshot
            ? `5-minute candle opened ${tickTime(snapshot.candle_time)}`
            : 'Waiting for a closed futures candle';

        for (const optionType of ['ce', 'pe']) {
            const symbol = stream?.[`atm_${optionType}_symbol`];
            const quoteTime = stream?.[`atm_${optionType}_time`];
            const quotePrice = stream?.[`atm_${optionType}_price`];
            document.getElementById(`atm-${optionType}-contract`).textContent = symbol || (hasAtmSupport ? 'Selecting ATM' : 'Worker update needed');
            document.getElementById(`atm-${optionType}-price`).textContent = money(quotePrice);
            document.getElementById(`atm-${optionType}-note`).textContent = stream?.atm_error
                ? `ATM ${stream.atm_target_strike || ''} unavailable; check Laravel log`
                : !hasAtmSupport
                    ? 'Restart stream worker to enable ATM quotes'
                    : workerNeedsRestart
                        ? 'Restart stream worker to enable NIFTY spot ATM selection'
                : stream?.atm_strike
                    ? `NIFTY spot ATM ${stream.atm_strike} · weekly expiry ${stream.atm_expiry || 'selecting'} · ${quoteTime ? 'tick ' + tickTime(quoteTime) : 'waiting for option tick'}`
                    : 'Waiting for NIFTY spot tick';
        }

        const realizedPnlByStrategy = data.realized_pnl_by_strategy || {};
        updatePnl('realized-pnl-heikin', realizedPnlByStrategy.futures_5m);
        updatePnl('realized-pnl-options', realizedPnlByStrategy.atm_options_1m);

        const allOpenPositions = data.open_trades || (data.open_trade ? [data.open_trade] : []);
        renderOpenPositions('heikin-open-position', allOpenPositions.filter((position) => position.strategy !== 'atm_options_1m'));
        renderOpenPositions('options-open-position', allOpenPositions.filter((position) => position.strategy === 'atm_options_1m'));

        // Enable/disable monitor button based on strategy data availability
        const monitorBtn = document.getElementById('monitor-toggle');
        monitorBtn.disabled = !optionStrategy;

        // Run monitor logic on every update
        processMonitorUpdate(optionStrategy);

        const optionStrategyStatus = document.getElementById('option-strategy-status');
        if (!optionStrategy) {
            optionStrategyStatus.innerHTML = workerNeedsRestart
                ? '<div class="position-empty">Restart the stream worker to load ATM CE/PE Supertrend values.</div>'
                : '<div class="position-empty">Waiting for the current ATM CE and PE contracts.</div>';
        } else {
            const renderOptionSide = (label, side) => {
                const direction = !side.ready
                    ? optionStrategy.history_error
                        ? 'HISTORY DELAYED'
                        : 'HISTORY INCOMPLETE'
                    : side.direction
                        ? side.direction.toUpperCase()
                        : 'WARMING UP';
                const directionClass = side.direction === 'green' ? 'positive' : side.direction === 'red' ? 'negative' : 'muted';
                const readiness = `${side.candle_count}/${optionStrategy.minimum_candles} closed candles`;

                return `<div class="strategy-side"><strong>${label} · ${escapeHtml(side.symbol)} · <span class="${directionClass}">${escapeHtml(direction)}</span></strong><span>Supertrend ${escapeHtml(money(side.supertrend_price))} · ${escapeHtml(readiness)}${side.candle_time ? ` · last closed ${escapeHtml(time(side.candle_time))}` : ''}</span></div>`;
            };
            const pending = optionStrategy.pending_entry;
            const position = optionStrategy.open_position;
            const callLotSize = Number(optionStrategy.ce.lot_size || 65);
            const putLotSize = Number(optionStrategy.pe.lot_size || 65);
            const paperLots = {{ max(1, (int) $settings['paperLots']) }};
            document.getElementById('option-lot-summary').textContent = callLotSize === putLotSize
                ? `${paperLots} lot(s) × ${callLotSize} = ${paperLots * callLotSize} qty`
                : `${paperLots} lot(s) · CE ${callLotSize} / PE ${putLotSize} qty per lot`;
            const historyRetry = optionStrategy.history_retry_at
                ? ` History backfill retry at ${tickTime(optionStrategy.history_retry_at)}.`
                : '';
            optionStrategyStatus.innerHTML = `<div class="strategy-sides">${renderOptionSide('ATM CE', optionStrategy.ce)}${renderOptionSide('ATM PE', optionStrategy.pe)}</div><div class="position-detail">NIFTY spot reference ${escapeHtml(money(stream?.atm_reference_price))} · ATM ${escapeHtml(optionStrategy.atm_strike)} · weekly expiry ${escapeHtml(optionStrategy.expiry)} · ATR ${escapeHtml(optionStrategy.atr_period)} · multiplier ${escapeHtml(optionStrategy.multiplier)}</div>`;
            const confirmed = optionStrategy.confirmed_entry || null;
            document.getElementById('option-strategy-rule').textContent = position
                ? `Open short ${position.option_type} · ${position.symbol}. Exit when this held option’s Supertrend flips red to green on a closed 1-minute candle. Force-close at ${optionStrategy.squareoff_time || "15:20"} IST.`
                : confirmed
                    ? `Signal confirmed ·  entry · waiting for the next candle's first tick to capture the real open price.`
                : pending
                    ? `Waiting to short ${pending.option_type}: the opposite option must be green and the selected option must close below its previous candle low.`
                    : optionStrategy.history_error
                        ? `Option history is incomplete: ${optionStrategy.history_error}. Signals wait until enough closed candles are available.${historyRetry}`
                    : `Entry: an option Supertrend flips green to red, the opposite option is green, and the red option closes below the previous candle low (9:15–14:35 IST). Exit: the held option flips red to green on a closed 1-minute candle. No new entries after ${optionStrategy.entry_cutoff_time || "14:35"} IST - all open positions force-closed at ${optionStrategy.squareoff_time || "15:20"} IST.`;
        }

        const alerts = data.alerts || [];
        document.getElementById('alerts-body').innerHTML = alerts.length
            ? alerts.map((alert) => `<tr><td>${escapeHtml(time(alert.entry_time || alert.signal_time))}</td><td class="${alert.direction === 'bearish' ? 'negative' : 'positive'}">${escapeHtml(alert.direction.toUpperCase())}</td><td>${escapeHtml(money(alert.futures_price))}</td><td>${escapeHtml(money(alert.entry_futures_price))}</td><td>SELL ${escapeHtml(alert.option_type)} · ${escapeHtml(alert.strike)} monthly</td><td>${escapeHtml(money(alert.option_price))}</td></tr>`).join('')
            : '<tr><td class="empty-row" colspan="6">No entry alerts yet.</td></tr>';

        const trades = data.trades || [];
        renderTradeHistory('heikin-trades-body', trades.filter((trade) => trade.strategy !== 'atm_options_1m'));
        renderTradeHistory('options-trades-body', trades.filter((trade) => trade.strategy === 'atm_options_1m'));

        document.getElementById('last-scan').textContent = data.last_scan_at
            ? 'Last closed candle ' + time(data.last_scan_at)
            : '';

        for (const flipEvent of data.flip_events || []) {
            if (!flipEvent.id || knownFlipEventIds.has(flipEvent.id)) continue;

            knownFlipEventIds.add(flipEvent.id);

            if (flipSoundEnabled) {
                playFlipSound();
                showToast(`${flipEvent.direction.toUpperCase()} Supertrend flip · ${time(flipEvent.signal_time)}`);
            }
        }

        for (const alert of alerts) {
            if (!knownAlertIds.has(alert.id)) {
                if (knownAlertIds.size > 0) {
                    showToast(`${alert.direction.toUpperCase()} entry · SELL ${alert.option_type} ${alert.strike} · ${alert.option_symbol}`);
                    if ('Notification' in window && Notification.permission === 'granted') {
                        new Notification('NIFTY paper-trade entry', { body: `${alert.direction.toUpperCase()} · SELL ${alert.option_symbol}` });
                    }
                }
                knownAlertIds.add(alert.id);
            }
        }
    }

    document.getElementById('flip-sound-toggle').addEventListener('click', async (event) => {
        const button = event.currentTarget;

        if (flipSoundEnabled) {
            flipSoundEnabled = false;
            button.setAttribute('aria-pressed', 'false');
            button.textContent = 'Enable flip sound';

            return;
        }

        if (!('AudioContext' in window)) {
            showToast('This browser does not support flip audio.', true);

            return;
        }

        try {
            flipAudioContext ??= new AudioContext();
            await flipAudioContext.resume();
            flipSoundEnabled = true;
            button.setAttribute('aria-pressed', 'true');
            button.textContent = 'Flip sound on';
            playFlipSound();
            showToast('Flip sound enabled for this tab.');
        } catch (error) {
            showToast(`Could not enable flip sound: ${error instanceof Error ? error.message : 'browser audio could not start.'}`, true);
        }
    });

    // ── Live Signal Monitor ──────────────────────────────────────────────────
    let monitorActive = false;
    let monitorAudioContext = null;
    let monitorSignalLog = [];
    let prevCeDirection = null;
    let prevPeDirection = null;
    let prevOpenTradeId = null;
    let prevPendingEntry = null;
    const MAX_LOG_ROWS = 50;

    function monitorSound(type) {
        try {
            monitorAudioContext ??= new AudioContext();
            monitorAudioContext.resume();
            const ctx = monitorAudioContext;
            const now = ctx.currentTime;
            const freqs = type === 'entry' ? [660, 880, 1100] : type === 'exit' ? [880, 660] : [440, 440];
            freqs.forEach((freq, i) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                const start = now + i * 0.15;
                osc.type = type === 'entry' ? 'triangle' : 'sine';
                osc.frequency.setValueAtTime(freq, start);
                gain.gain.setValueAtTime(0.001, start);
                gain.gain.exponentialRampToValueAtTime(0.2, start + 0.03);
                gain.gain.exponentialRampToValueAtTime(0.001, start + 0.18);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(start);
                osc.stop(start + 0.2);
            });
        } catch (_) {}
    }

    function addSignalLog(type, description, timestamp) {
        monitorSignalLog.unshift({ type, description, timestamp: timestamp || new Date().toISOString() });
        if (monitorSignalLog.length > MAX_LOG_ROWS) monitorSignalLog.pop();
        renderMonitorLog();
    }

    function renderMonitorLog() {
        const container = document.getElementById('monitor-signal-log');
        const count = document.getElementById('monitor-log-count');
        if (monitorSignalLog.length === 0) {
            container.innerHTML = '<div style="text-align:center;color:#8a968f;font-size:13px;padding:14px 0">No signals yet.</div>';
            count.textContent = 'No signals yet';
            return;
        }
        count.textContent = monitorSignalLog.length + ' signal' + (monitorSignalLog.length > 1 ? 's' : '');
        container.innerHTML = monitorSignalLog.map(row => {
            const cls = row.type === 'entry' ? 'entry-log' : row.type === 'exit' ? 'exit-log' : 'waiting-log';
            const label = row.type === 'entry' ? '🔴 ENTRY' : row.type === 'exit' ? '🟢 EXIT' : '⏳ WAIT';
            return `<div class="signal-log-row ${cls}"><span class="log-time">${escapeHtml(tickTime(row.timestamp))}</span><span class="log-type">${label}</span><span class="log-desc">${escapeHtml(row.description)}</span></div>`;
        }).join('');
    }

    function showSignalBanner(type, title, detail) {
        const banner = document.getElementById('monitor-signal-banner');
        banner.className = 'signal-banner ' + type;
        const icon = type === 'entry' ? '🚨' : type === 'exit' ? '✅' : '⏳';
        banner.innerHTML = `<div class="signal-icon">${icon}</div><div><div class="signal-title">${escapeHtml(title)}</div><div class="signal-detail">${escapeHtml(detail)}</div></div>`;
        banner.style.display = 'flex';
        // hide after 30 seconds if no new signal
        clearTimeout(banner._hideTimer);
        banner._hideTimer = setTimeout(() => { banner.style.display = 'none'; }, 30000);
    }

    function updateMonitorBadge(id, badgeId, direction, supertrendPrice) {
        const badge = document.getElementById(badgeId);
        const dirEl = document.getElementById(id + '-dir');
        const priceEl = document.getElementById(id + '-price');
        if (!direction) {
            badge.className = 'dir-badge muted-bg';
            dirEl.className = 'dir-badge-dir muted';
            dirEl.textContent = '—';
        } else {
            badge.className = 'dir-badge ' + direction;
            dirEl.className = 'dir-badge-dir ' + (direction === 'green' ? 'positive' : 'negative');
            dirEl.textContent = direction.toUpperCase();
        }
        priceEl.textContent = supertrendPrice != null ? 'Supertrend ' + money(supertrendPrice) : 'Supertrend —';
    }

    function processMonitorUpdate(optionStrategy) {
        if (!monitorActive || !optionStrategy) return;

        const ce = optionStrategy.ce;
        const pe = optionStrategy.pe;
        const pending = optionStrategy.pending_entry;
        const confirmedMon = optionStrategy.confirmed_entry || null;
        const openPos = optionStrategy.open_position;
        const ceDir = ce?.direction || null;
        const peDir = pe?.direction || null;
        const openTradeId = openPos?.id || null;

        // Update direction badges always
        updateMonitorBadge('monitor-ce', 'monitor-ce-badge', ceDir, ce?.supertrend_price);
        updateMonitorBadge('monitor-pe', 'monitor-pe-badge', peDir, pe?.supertrend_price);

        // Detect CE flip green → red OR red at open (signal for CE short entry)
        const ceJustWentRed = ceDir === 'red' && prevCeDirection !== 'red';
        if (ceJustWentRed) {
            const oppositeGreen = peDir === 'green';
            const isOpen = optionStrategy.ce?.candle_time && new Date(optionStrategy.ce.candle_time).getHours() === 3; // UTC 9:15-9:26 IST = 3:45-3:56 UTC
            const label = (prevCeDirection === null || prevCeDirection === undefined) ? 'CE red at open' : 'CE flipped red';
            const msg = oppositeGreen
                ? `${label}. PE is green. Waiting for CE to close below previous candle low for entry confirmation.`
                : `${label} but PE is NOT green (${peDir || '—'}). Entry condition not met.`;
            addSignalLog('waiting', msg, optionStrategy.updated_at);
            if (oppositeGreen) {
                monitorSound('waiting');
                showSignalBanner('waiting', `CE Supertrend RED — Watching for entry`, msg);
                showToast(`⚡ ${label} · PE green · Watching for entry confirmation`);
            }
        }

        // Detect PE flip green → red OR red at open (signal for PE short entry)
        const peJustWentRed = peDir === 'red' && prevPeDirection !== 'red';
        if (peJustWentRed) {
            const oppositeGreen = ceDir === 'green';
            const label = (prevPeDirection === null || prevPeDirection === undefined) ? 'PE red at open' : 'PE flipped red';
            const msg = oppositeGreen
                ? `${label}. CE is green. Waiting for PE to close below previous candle low for entry confirmation.`
                : `${label} but CE is NOT green (${ceDir || '—'}). Entry condition not met.`;
            addSignalLog('waiting', msg, optionStrategy.updated_at);
            if (oppositeGreen) {
                monitorSound('waiting');
                showSignalBanner('waiting', `PE Supertrend RED — Watching for entry`, msg);
                showToast(`⚡ ${label} · CE green · Watching for entry confirmation`);
            }
        }

        // Detect confirmed entry (signal candle closed, waiting for next tick)
        if (confirmedMon !== null && prevPendingEntry !== null && pending === null && openTradeId === null) {
            const msg = `Signal candle closed · ${confirmedMon.option_type} · waiting for the next candle's first tick to record the real entry price.`;
            addSignalLog('waiting', msg, optionStrategy.updated_at);
            monitorSound('waiting');
            showSignalBanner('waiting', `⏳ ${confirmedMon.option_type} Entry confirmed — capturing open price`, msg);
        }

        // Detect new open trade (entry filled at next-candle first tick)
        if (openTradeId !== null && openTradeId !== prevOpenTradeId && prevOpenTradeId === null) {
            const symbol = openPos.symbol || openPos.option_type;
            const msg = `ENTRY: Short ${openPos.option_type} · ${symbol}. Exit when this option flips red to green.`;
            addSignalLog('entry', msg, optionStrategy.updated_at);
            monitorSound('entry');
            showSignalBanner('entry', `🚨 ENTRY — Short ${openPos.option_type} · ${symbol}`, 'Filled at next-candle open price.');
            showToast(`🚨 ENTRY · Short ${openPos.option_type} · ${symbol}`);
            if ('Notification' in window && Notification.permission === 'granted') {
                new Notification('ATM 1-min Entry', { body: `Short ${openPos.option_type} · ${symbol}` });
            }
        }

        // Detect trade closed (exit — held option flipped red to green)
        if (prevOpenTradeId !== null && openTradeId === null) {
            const msg = `EXIT: Held option Supertrend flipped red to green. Position closed. Looking for next entry.`;
            addSignalLog('exit', msg, optionStrategy.updated_at);
            monitorSound('exit');
            showSignalBanner('exit', '✅ EXIT — Held option flipped GREEN', 'Red-to-green flip on a closed 1-minute candle. Ready for next entry.');
            showToast('✅ EXIT · Supertrend flipped green · Position closed');
            if ('Notification' in window && Notification.permission === 'granted') {
                new Notification('ATM 1-min Exit', { body: 'Held option flipped red to green. Position closed.' });
            }
        }

        // Update monitor status text
        const statusText = document.getElementById('monitor-status-text');
        if (openPos) {
            statusText.textContent = `IN TRADE: Short ${openPos.option_type} · ${openPos.symbol} · Exit on red-to-green flip.`;
            statusText.style.color = '#bf514d';
            statusText.style.fontWeight = '700';
        } else if (confirmedMon) {
            statusText.textContent = `Signal confirmed · ${confirmedMon.option_type} · waiting for next candle's first tick (real entry price).`;
            statusText.style.color = '#c98c2c';
            statusText.style.fontWeight = '700';
        } else if (pending) {
            statusText.textContent = `Waiting: ${pending.option_type} flipped red + opposite green · confirming close below previous low.`;
            statusText.style.color = '#c98c2c';
            statusText.style.fontWeight = '700';
        } else {
            statusText.textContent = 'Monitoring CE & PE 1-minute Supertrend for flip signals.';
            statusText.style.color = '#176348';
            statusText.style.fontWeight = '600';
        }

        prevCeDirection = ceDir;
        prevPeDirection = peDir;
        prevOpenTradeId = openTradeId;
        prevPendingEntry = pending;
    }

    document.getElementById('monitor-toggle').addEventListener('click', async () => {
        const btn = document.getElementById('monitor-toggle');
        if (!monitorActive) {
            try {
                if ('AudioContext' in window) {
                    monitorAudioContext ??= new AudioContext();
                    await monitorAudioContext.resume();
                }
            } catch (_) {}
            if ('Notification' in window && Notification.permission === 'default') {
                Notification.requestPermission();
            }
            monitorActive = true;
            btn.textContent = 'Stop Monitoring';
            btn.className = 'monitor-btn on';
            document.getElementById('monitor-status-text').textContent = 'Monitoring CE & PE 1-minute Supertrend for flip signals.';
            document.getElementById('monitor-status-text').style.color = '#176348';
            showToast('Live signal monitor started.');
        } else {
            monitorActive = false;
            btn.textContent = 'Start Monitoring';
            btn.className = 'monitor-btn off';
            document.getElementById('monitor-status-text').textContent = 'Enable monitoring to receive entry and exit alerts.';
            document.getElementById('monitor-status-text').style.color = '#77867d';
            document.getElementById('monitor-status-text').style.fontWeight = '400';
            document.getElementById('monitor-signal-banner').style.display = 'none';
            showToast('Live signal monitor stopped.');
        }
    });
    // ── End Live Signal Monitor ───────────────────────────────────────────────

    async function refreshDashboard() {
        try {
            const response = await fetch('{{ route('dashboard.data') }}', { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Could not load dashboard data.');
            renderDashboard(await response.json());
        } catch (error) {
            document.getElementById('stream-message').textContent = error.message;
        }
    }

    refreshDashboard();
    setInterval(refreshDashboard, 5000);
</script>
</body>
</html>
