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
        button{font:inherit;border:0;cursor:pointer}.primary{background:#176348;color:#fff;padding:11px 16px;border-radius:10px;font-weight:700;box-shadow:0 6px 14px #17634824}.primary:hover{background:#124d38}.primary:disabled,.primary[aria-disabled=true]{opacity:.5;cursor:not-allowed;pointer-events:none}
        .sound-toggle{background:#fff;color:#315348;border:1px solid #dce7e1;border-radius:999px;padding:8px 12px;font-size:12px;font-weight:700}.sound-toggle[aria-pressed=true]{background:#e4f4eb;color:#176348}.sound-toggle:disabled{opacity:.55;cursor:not-allowed}
        .intro{display:flex;justify-content:space-between;align-items:flex-end;margin:42px 0 23px}.eyebrow{font-size:11px;color:#74847b;text-transform:uppercase;letter-spacing:.14em;font-weight:750}.intro h1{font-size:32px;letter-spacing:-1.3px;margin:9px 0 8px}.intro p{margin:0;color:#6b7972;font-size:14px}
        .status-line{justify-content:flex-start;color:#718078;font-size:12px;margin-bottom:20px}
        .dashboard-tabs{display:flex;gap:8px;margin:24px 0 10px;border-bottom:1px solid #dfe7e2;overflow-x:auto}.dashboard-tab{padding:12px 16px;background:transparent;color:#68776f;border-bottom:3px solid transparent;font-size:13px;font-weight:700;white-space:nowrap}.dashboard-tab[aria-selected=true]{color:#176348;border-color:#176348}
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
        .market-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin-bottom:16px}.market-controls{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px}.market-stat-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:14px 0}.market-stat{background:#f6faf7;border-radius:10px;padding:12px}.market-stat span{display:block;color:#77867d;font-size:11px}.market-stat strong{display:block;margin-top:6px;font-size:16px}.market-note{color:#77867d;font-size:12px;line-height:1.55;margin:9px 0 14px}
        .rsi-date{background:#fff;color:#315348;border:1px solid #dce7e1;border-radius:999px;padding:8px 12px;font:inherit;font-size:12px}
        .option-chart{width:100%;height:220px;display:block}.option-chart text{font:11px Inter,ui-sans-serif,system-ui,sans-serif;fill:#77867d}.chart-legend{display:flex;gap:14px;flex-wrap:wrap;color:#718078;font-size:11px;margin-top:9px}.chart-key{display:inline-flex;align-items:center;gap:6px}.chart-swatch{width:10px;height:10px;border-radius:50%;display:inline-block}.buildup-label{display:inline-block;border-radius:999px;padding:4px 7px;background:#edf2ef;font-size:10px;font-weight:700;text-transform:capitalize}.buildup-label.long_buildup,.buildup-label.short_covering{background:#e4f4eb;color:#176348}.buildup-label.short_buildup,.buildup-label.long_unwinding{background:#fdf0ef;color:#a94440}.heat-positive{background:#e4f4eb}.heat-negative{background:#fdf0ef}.backtest-result{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-top:14px}.backtest-result .market-stat{min-height:70px}
        @media(max-width:900px){.market-grid{grid-template-columns:1fr}.market-stat-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
        @media(max-width:900px){.metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.columns{grid-template-columns:1fr}}
        @media(max-width:560px){.shell{padding:18px 15px 34px}.topbar{align-items:flex-start}.top-actions{gap:8px;align-items:flex-end;flex-direction:column}.intro{margin-top:32px;align-items:flex-start;gap:15px;flex-direction:column}.intro h1{font-size:28px}.metrics{gap:9px}.card{padding:15px}.metric-value{font-size:19px}.setup ul,.strategy-sides,.backtest-result{grid-template-columns:1fr 1fr}.dashboard-tabs{gap:0}.dashboard-tab{flex:1;padding:11px 6px;font-size:11px}}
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
            <button id="screener-tab" class="dashboard-tab" type="button" role="tab" aria-selected="false" aria-controls="screener-dashboard" tabindex="-1">Stock screener</button>
            <button id="fno-arbitrage-tab" class="dashboard-tab" type="button" role="tab" aria-selected="false" aria-controls="fno-arbitrage-dashboard" tabindex="-1">F&amp;O arbitrage</button>
            <button id="rsi-tab" class="dashboard-tab" type="button" role="tab" aria-selected="false" aria-controls="rsi-dashboard" tabindex="-1">RSI backtest</button>
            <button id="previous-day-break-tab" class="dashboard-tab" type="button" role="tab" aria-selected="false" aria-controls="previous-day-break-dashboard" tabindex="-1">Previous day break</button>
            <button id="orb-tab" class="dashboard-tab" type="button" role="tab" aria-selected="false" aria-controls="orb-dashboard" tabindex="-1">Opening range breakout (ORB)</button>
            <button id="previous-period-break-tab" class="dashboard-tab" type="button" role="tab" aria-selected="false" aria-controls="previous-period-break-dashboard" tabindex="-1">Previous week/month break</button>
            <button id="market-tab" class="dashboard-tab" type="button" role="tab" aria-selected="false" aria-controls="market-dashboard" tabindex="-1">Market intelligence</button>
            <button id="option-chain-tab" class="dashboard-tab" type="button" role="tab" aria-selected="false" aria-controls="option-chain-dashboard" tabindex="-1">Option chain</button>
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

        <section id="screener-dashboard" role="tabpanel" aria-labelledby="screener-tab" hidden>
            <div class="intro">
                <div>
                    <div class="eyebrow">NSE momentum radar</div>
                    <h1>Volatile &amp; Momentum Stocks</h1>
                    <p>All NSE equity symbols · ATR volatility · momentum · volume expansion · Supertrend</p>
                </div>
                <a id="stock-screener-csv" class="primary" href="/dashboard/stock-screener.csv?timeframe=daily&amp;limit=100">Download CSV</a>
            </div>

            <section class="card" style="margin-bottom:16px">
                <div class="section-head">
                    <h2>Stock screener results</h2>
                    <span id="stock-screener-status">Select a timeframe and run the scan</span>
                </div>
                <div class="monitor-bar">
                    <select id="stock-screener-timeframe" class="sound-toggle" aria-label="Screener timeframe">
                        <option value="5-minute">5-minute</option>
                        <option value="15-minute">15-minute</option>
                        <option value="daily" selected>Daily</option>
                    </select>
                    <button id="stock-screener-run" class="monitor-btn on" type="button">Scan NSE stocks</button>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Symbol</th><th>Close</th><th>Momentum</th><th>Volatility</th><th>Volume ratio</th><th>Supertrend</th><th>Score</th></tr></thead>
                        <tbody id="stock-screener-body"><tr><td class="empty-row" colspan="7">Run a scan to rank highly volatile and momentum stocks.</td></tr></tbody>
                    </table>
                </div>
            </section>
        </section>

        <section id="fno-arbitrage-dashboard" role="tabpanel" aria-labelledby="fno-arbitrage-tab" hidden>
            <div class="intro">
                <div>
                    <div class="eyebrow">Cash-futures basis scanner</div>
                    <h1>F&amp;O Stock Arbitrage</h1>
                    <p>NSE spot vs the next two NFO futures expiries · absolute and annualized basis</p>
                </div>
                <button id="fno-arbitrage-run" class="primary" type="button">Refresh scanner</button>
            </div>

            <section class="metrics">
                <article class="card"><div class="metric-label">F&amp;O stocks scanned</div><div id="fno-arbitrage-scanned" class="metric-value">—</div><div class="metric-note">Stocks with both spot and futures</div></article>
                <article class="card"><div class="metric-label">Opportunities</div><div id="fno-arbitrage-count" class="metric-value">—</div><div id="fno-arbitrage-threshold" class="metric-note">Above 1% difference</div></article>
                <article class="card"><div class="metric-label">Highest cash-futures difference</div><div id="fno-arbitrage-highest" class="metric-value">—</div><div id="fno-arbitrage-symbol" class="metric-note">Waiting for scan</div></article>
                <article class="card"><div class="metric-label">Last sample</div><div id="fno-arbitrage-sampled" class="metric-value">—</div><div id="fno-arbitrage-status" class="metric-note">Auto-refresh every 30 seconds</div></article>
            </section>

            <section class="card" style="margin-bottom:16px">
                <div class="section-head">
                    <h2>Cash-futures basis opportunities</h2>
                    <span id="fno-arbitrage-list-status">Run the scanner to compare all F&amp;O stocks</span>
                </div>
                <div class="monitor-bar">
                    <select id="fno-arbitrage-expiry-select" class="sound-toggle" aria-label="Futures expiry">
                        <option value="1">Nearest expiry</option>
                        <option value="2" selected>Next 2 expiries</option>
                    </select>
                    <select id="fno-arbitrage-threshold-select" class="sound-toggle" aria-label="Minimum cash-futures difference">
                        <option value="0">Difference: show all</option>
                        <option value="0.5">Difference: above 0.5%</option>
                        <option value="1" selected>Difference: above 1%</option>
                        <option value="2">Difference: above 2%</option>
                        <option value="5">Difference: above 5%</option>
                    </select>
                    <label class="sound-toggle" style="display:flex;align-items:center;gap:8px">
                        Browser alerts
                        <input id="fno-arbitrage-alert-toggle" type="checkbox" checked>
                    </label>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Symbol</th><th>Spot</th><th>Expiry</th><th>Futures</th><th>Difference ₹</th><th>Difference %</th><th>Annualized %</th><th>Suggestion</th></tr></thead>
                        <tbody id="fno-arbitrage-body"><tr><td class="empty-row" colspan="8">Run the scanner to rank cash-futures opportunities.</td></tr></tbody>
                    </table>
                </div>
            </section>
        </section>

        <section id="rsi-dashboard" role="tabpanel" aria-labelledby="rsi-tab" hidden>
            <div class="intro">
                <div>
                    <div class="eyebrow">Historical signal scan</div>
                    <h1>Triple RSI Backtest</h1>
                    <p>Long when RSI(7), RSI(14), and RSI(21) are all above 60; short when all are below 40 · entry price uses the completed candle close</p>
                </div>
                <a id="rsi-export" class="primary" href="#" aria-disabled="true">Download Excel-compatible CSV</a>
            </div>

            <section class="card">
                <div class="section-head">
                    <h2>RSI trades</h2>
                    <span id="rsi-status">Choose an instrument, timeframe, and date range.</span>
                </div>
                <div class="market-controls">
                    <select id="rsi-instrument" class="sound-toggle" aria-label="RSI instrument">
                        <option value="">Loading index and F&amp;O instruments...</option>
                    </select>
                    <select id="rsi-timeframe" class="sound-toggle" aria-label="RSI timeframe">
                        @foreach ($rsiTimeframeGroups as $group => $timeframes)
                            <optgroup label="{{ $group }}">
                                @foreach ($timeframes as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <input id="rsi-start-date" class="rsi-date" type="date" aria-label="Backtest start date"
                        min="2000-01-01"
                        max="{{ \Carbon\CarbonImmutable::now(config('angelone.timezone'))->toDateString() }}"
                        value="{{ \Carbon\CarbonImmutable::now(config('angelone.timezone'))->subDays(6)->toDateString() }}">
                    <input id="rsi-end-date" class="rsi-date" type="date" aria-label="Backtest end date"
                        min="2000-01-01"
                        max="{{ \Carbon\CarbonImmutable::now(config('angelone.timezone'))->toDateString() }}"
                        value="{{ \Carbon\CarbonImmutable::now(config('angelone.timezone'))->toDateString() }}">
                    <button id="rsi-run" class="monitor-btn on" type="button" disabled>Run RSI backtest</button>
                </div>
                <p class="market-note">The first intraday candle of each session is ignored for entries. Entry uses the completed signal candle close; the initial stop is the previous candle low for longs or high for shorts. A 100-point move activates trailing instead of closing the trade; the stop then ratchets to the previous candle low for longs or high for shorts. Stop checks begin on the next candle, and a stop takes priority if stop and target are both touched in one candle. Daily and higher timeframe candles are not skipped.</p>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Direction</th><th>Entry date</th><th>Entry time</th><th>Entry close</th><th>Initial SL</th><th>Current SL</th><th>Target (100 pts)</th><th>Exit date</th><th>Exit time</th><th>Exit price</th><th>Status</th><th>Points</th><th>RSI 7</th><th>RSI 14</th><th>RSI 21</th></tr></thead>
                        <tbody id="rsi-results-body"><tr><td class="empty-row" colspan="15">Run a backtest to find trades.</td></tr></tbody>
                    </table>
                </div>
            </section>
        </section>

        <section id="previous-day-break-dashboard" role="tabpanel" aria-labelledby="previous-day-break-tab" hidden>
            <div class="intro">
                <div>
                    <div class="eyebrow">Historical signal scan</div>
                    <h1>Previous Day High/Low Break</h1>
                    <p>Enter at the breakout candle close beyond the prior trading day high/low · stop at the previous candle extreme</p>
                </div>
                <a id="previous-day-break-export" class="primary" href="#" aria-disabled="true">Download Excel-compatible CSV</a>
            </div>

            <section class="card">
                <div class="section-head">
                    <h2>Breakout trades</h2>
                    <span id="previous-day-break-status">Choose an instrument, timeframe, and date range.</span>
                </div>
                <div class="market-controls">
                    <select id="previous-day-break-instrument" class="sound-toggle" aria-label="Previous day break instrument">
                        <option value="">Loading index and F&amp;O instruments...</option>
                    </select>
                    <select id="previous-day-break-timeframe" class="sound-toggle" aria-label="Previous day break timeframe">
                        @foreach ($previousDayBreakTimeframeGroups as $group => $timeframes)
                            <optgroup label="{{ $group }}">
                                @foreach ($timeframes as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <input id="previous-day-break-start-date" class="rsi-date" type="date" aria-label="Backtest start date"
                        min="2000-01-01"
                        max="{{ \Carbon\CarbonImmutable::now(config('angelone.timezone'))->toDateString() }}"
                        value="{{ \Carbon\CarbonImmutable::now(config('angelone.timezone'))->subDays(6)->toDateString() }}">
                    <input id="previous-day-break-end-date" class="rsi-date" type="date" aria-label="Backtest end date"
                        min="2000-01-01"
                        max="{{ \Carbon\CarbonImmutable::now(config('angelone.timezone'))->toDateString() }}"
                        value="{{ \Carbon\CarbonImmutable::now(config('angelone.timezone'))->toDateString() }}">
                    <button id="previous-day-break-run" class="monitor-btn on" type="button" disabled>Run breakout backtest</button>
                </div>
                <p class="market-note">One row represents one breakout. Crossing either previous-day level upward (from below to above) is a buy; crossing downward (from above to below) is a sell. Entries use the breakout candle close; the stop is the previous candle high for shorts or low for longs. For a breakout on the session's first candle, use that candle's high/low for the initial stop. Ignore opening-gap trades when initial stop distance exceeds {{ $previousDayBreakGapStopLimit }} points. A fresh close crossing back through either level can trigger another trade. Entries confirmed after 2:30 PM are ignored. Risk is the entry-to-stop distance. At +2R the stop moves to breakeven; at +3R it moves to +2R, at +4R to +3R, and continues one R behind. The stop update applies to the next candle. The table reports maximum favourable points, R achieved, and the 3:20 PM exit if not stopped. If a candle reaches the active stop, that candle is not counted as favourable because OHLC data cannot show which happened first.</p>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Direction</th><th>Entry date</th><th>Entry time</th><th>Entry price</th><th>Previous day level</th><th>Initial SL</th><th>SL points</th><th>Trailing SL at exit</th><th>Favour points</th><th>Max R achieved</th><th>Highest whole RR</th><th>Exit date</th><th>Exit time</th><th>Exit price</th><th>Exit reason</th><th>Points</th><th>Status</th></tr></thead>
                        <tbody id="previous-day-break-results-body"><tr><td class="empty-row" colspan="17">Run a backtest to find breakouts.</td></tr></tbody>
                    </table>
                </div>
            </section>
        </section>

        <section id="orb-dashboard" role="tabpanel" aria-labelledby="orb-tab" hidden>
            <div class="intro">
                <div>
                    <div class="eyebrow">Historical signal scan</div>
                    <h1>Opening Range Breakout (ORB)</h1>
                    <p>The selected timeframe defines the opening range from 09:15 IST; breakouts are checked after that candle closes.</p>
                </div>
                <a id="orb-export" class="primary" href="#" aria-disabled="true">Download Excel-compatible CSV</a>
            </div>

            <section class="card">
                <div class="section-head">
                    <h2>Breakout trades</h2>
                    <span id="orb-status">Choose an instrument, timeframe, and date range.</span>
                </div>
                <div class="market-controls">
                    <select id="orb-instrument" class="sound-toggle" aria-label="ORB instrument">
                        <option value="">Loading index and F&amp;O instruments...</option>
                    </select>
                    <select id="orb-timeframe" class="sound-toggle" aria-label="ORB timeframe and opening range duration">
                        @foreach ($previousDayBreakTimeframeGroups as $group => $timeframes)
                            <optgroup label="{{ $group }}">
                                @foreach ($timeframes as $value => $label)
                                    @if ($value !== '4h')
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endif
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <input id="orb-start-date" class="rsi-date" type="date" aria-label="Backtest start date"
                        min="2000-01-01"
                        max="{{ \Carbon\CarbonImmutable::now(config('angelone.timezone'))->toDateString() }}"
                        value="{{ \Carbon\CarbonImmutable::now(config('angelone.timezone'))->subDays(6)->toDateString() }}">
                    <input id="orb-end-date" class="rsi-date" type="date" aria-label="Backtest end date"
                        min="2000-01-01"
                        max="{{ \Carbon\CarbonImmutable::now(config('angelone.timezone'))->toDateString() }}"
                        value="{{ \Carbon\CarbonImmutable::now(config('angelone.timezone'))->toDateString() }}">
                    <button id="orb-run" class="monitor-btn on" type="button" disabled>Run ORB backtest</button>
                </div>
                <p class="market-note">The first candle of each session sets the opening-range high and low; its timeframe is controlled by the dropdown. Breakouts are entered at the candle close after the range completes, with the previous candle extreme as the stop. Entry confirmations after 2:30 PM are ignored; trades exit at the trailing stop or 3:20 PM. At +2R the stop moves to breakeven; at +3R it moves to +2R, at +4R to +3R, and continues one R behind. The stop update applies to the next candle.</p>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Direction</th><th>Entry date</th><th>Entry time</th><th>Entry price</th><th>Opening range level</th><th>Initial SL</th><th>SL points</th><th>Trailing SL at exit</th><th>Favour points</th><th>Max R achieved</th><th>Highest whole RR</th><th>Exit date</th><th>Exit time</th><th>Exit price</th><th>Exit reason</th><th>Points</th><th>Status</th></tr></thead>
                        <tbody id="orb-results-body"><tr><td class="empty-row" colspan="17">Run a backtest to find breakouts.</td></tr></tbody>
                    </table>
                </div>
            </section>
        </section>

        <section id="previous-period-break-dashboard" role="tabpanel" aria-labelledby="previous-period-break-tab" hidden>
            <div class="intro">
                <div>
                    <div class="eyebrow">Historical signal scan</div>
                    <h1>Previous Week/Month High/Low Break</h1>
                    <p>Enter at the breakout candle close beyond the prior completed week or month high/low · carry the position until its stop or period close</p>
                </div>
                <a id="previous-period-break-export" class="primary" href="#" aria-disabled="true">Download Excel-compatible CSV</a>
            </div>

            <section class="card">
                <div class="section-head">
                    <h2>Breakout trades</h2>
                    <span id="previous-period-break-status">Choose an instrument, period, timeframe, and date range.</span>
                </div>
                <div class="market-controls">
                    <select id="previous-period-break-period" class="sound-toggle" aria-label="Previous reference period">
                        <option value="week">Previous week</option>
                        <option value="month">Previous month</option>
                    </select>
                    <select id="previous-period-break-instrument" class="sound-toggle" aria-label="Previous week or month break instrument">
                        <option value="">Loading index and F&amp;O instruments...</option>
                    </select>
                    <select id="previous-period-break-timeframe" class="sound-toggle" aria-label="Previous week or month break timeframe">
                        @foreach ($previousDayBreakTimeframeGroups as $group => $timeframes)
                            <optgroup label="{{ $group }}">
                                @foreach ($timeframes as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <input id="previous-period-break-start-date" class="rsi-date" type="date" aria-label="Backtest start date"
                        min="2000-01-01"
                        max="{{ \Carbon\CarbonImmutable::now(config('angelone.timezone'))->toDateString() }}"
                        value="{{ \Carbon\CarbonImmutable::now(config('angelone.timezone'))->subDays(6)->toDateString() }}">
                    <input id="previous-period-break-end-date" class="rsi-date" type="date" aria-label="Backtest end date"
                        min="2000-01-01"
                        max="{{ \Carbon\CarbonImmutable::now(config('angelone.timezone'))->toDateString() }}"
                        value="{{ \Carbon\CarbonImmutable::now(config('angelone.timezone'))->toDateString() }}">
                    <button id="previous-period-break-run" class="monitor-btn on" type="button" disabled>Run breakout backtest</button>
                </div>
                <p class="market-note">One row represents one breakout. Crossing either previous-period level upward (from below to above) is a buy; crossing downward (from above to below) is a sell. Entries use the breakout candle close, including confirmations after 2:30 PM. The initial stop is the previous candle high for shorts or low for longs; for a breakout on the session's first candle, use that candle's high/low. Ignore opening-gap trades when initial stop distance exceeds {{ $previousDayBreakGapStopLimit }} points. A fresh close crossing back through either level can trigger another trade. Positions carry across sessions and exit only at the active stop or the end of the selected week/month. At +2R the stop moves to breakeven; at +3R it moves to +2R, at +4R to +3R, and continues one R behind. The stop update applies to the next candle. If a candle reaches the active stop, that candle is not counted as favourable because OHLC data cannot show which happened first.</p>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Direction</th><th>Entry date</th><th>Entry time</th><th>Entry price</th><th>Previous period level</th><th>Initial SL</th><th>SL points</th><th>Trailing SL at exit</th><th>Favour points</th><th>Max R achieved</th><th>Highest whole RR</th><th>Exit date</th><th>Exit time</th><th>Exit price</th><th>Exit reason</th><th>Points</th><th>Status</th></tr></thead>
                        <tbody id="previous-period-break-results-body"><tr><td class="empty-row" colspan="17">Run a backtest to find breakouts.</td></tr></tbody>
                    </table>
                </div>
            </section>
        </section>

        <section id="market-dashboard" role="tabpanel" aria-labelledby="market-tab" hidden>
            <div class="intro">
                <div>
                    <div class="eyebrow">NSE derivatives pulse</div>
                    <h1>Market Intelligence</h1>
                    <p>Near-expiry F&amp;O movers · provider put-call ratios</p>
                </div>
            </div>

            <section class="card" style="margin-bottom:16px">
                <div class="section-head"><h2>Top F&amp;O gainers and losers</h2><span>Near expiry · derivatives universe, not all NSE cash stocks</span></div>
                <div class="market-controls">
                    <button id="market-summary-refresh" class="monitor-btn on" type="button">Refresh market data</button>
                    <span id="market-summary-status" class="position-detail">Open this tab to load current market data.</span>
                </div>
                <div class="market-grid">
                    <article>
                        <div class="section-head"><h2>Top gainers</h2><span>Percent change</span></div>
                        <div class="table-wrap"><table><thead><tr><th>Contract</th><th>LTP</th><th>Change</th><th>OI</th><th>Change OI</th></tr></thead><tbody id="market-gainers-body"><tr><td class="empty-row" colspan="5">Market data not loaded.</td></tr></tbody></table></div>
                    </article>
                    <article>
                        <div class="section-head"><h2>Top losers</h2><span>Percent change</span></div>
                        <div class="table-wrap"><table><thead><tr><th>Contract</th><th>LTP</th><th>Change</th><th>OI</th><th>Change OI</th></tr></thead><tbody id="market-losers-body"><tr><td class="empty-row" colspan="5">Market data not loaded.</td></tr></tbody></table></div>
                    </article>
                </div>
                <div class="section-head"><h2>Provider put-call ratio</h2><span>Aggregate ratio by underlying</span></div>
                <div class="table-wrap"><table><thead><tr><th>Underlying</th><th>PCR</th></tr></thead><tbody id="market-pcr-body"><tr><td class="empty-row" colspan="2">Market data not loaded.</td></tr></tbody></table></div>
            </section>
        </section>

        <section id="option-chain-dashboard" role="tabpanel" aria-labelledby="option-chain-tab" hidden>
            <div class="intro">
                <div>
                    <div class="eyebrow">NSE derivatives analysis</div>
                    <h1>Option Chain</h1>
                    <p>Choose an underlying, expiry, and strike window to inspect live quotes and OI.</p>
                </div>
            </div>
            <section class="card">
                <div class="section-head"><h2>Option chain</h2><span>Current quotes · change OI versus previous trading close</span></div>
                <div class="market-controls">
                    <label for="market-underlying" class="metric-label">Underlying</label>
                    <select id="market-underlying" class="sound-toggle" aria-label="Option-chain underlying"><option value="NIFTY">NIFTY</option></select>
                    <label for="market-expiry" class="metric-label">Expiry</label>
                    <select id="market-expiry" class="sound-toggle" aria-label="Option-chain expiry" disabled><option value="">Select expiry</option></select>
                    <label for="market-strike-count" class="metric-label">Number of strikes</label>
                    <select id="market-strike-count" class="sound-toggle" aria-label="Option-chain strike count">
                        <option value="5">5</option>
                        <option value="11" selected>11</option>
                        <option value="21">21</option>
                    </select>
                    <button id="market-chain-load" class="monitor-btn on" type="button">Load option chain</button>
                    <label class="position-detail"><input id="market-chain-auto-refresh" type="checkbox" checked> Auto-refresh every 30 sec</label>
                    <span id="market-chain-status" class="position-detail">Choose an underlying and expiry.</span>
                </div>
                <div class="market-controls">
                    <label for="market-history-days" class="metric-label">History</label>
                    <select id="market-history-days" class="sound-toggle" aria-label="Option-chain history period">
                        <option value="1" selected>Today</option>
                        <option value="7">7 days</option>
                        <option value="30">30 days</option>
                    </select>
                    <button id="market-history-load" class="monitor-btn off" type="button">Load five-minute history</button>
                    <span id="market-history-status" class="position-detail">Samples are recorded while this tab remains open and auto-refresh is enabled.</span>
                </div>
                <div id="market-chain-stats" class="market-stat-grid" hidden>
                    <div class="market-stat"><span>Spot price</span><strong id="market-chain-spot">—</strong></div>
                    <div class="market-stat"><span>Spot change</span><strong id="market-chain-spot-change">—</strong></div>
                    <div class="market-stat"><span>PCR · visible strikes</span><strong id="market-chain-pcr">—</strong></div>
                    <div class="market-stat"><span>Change-OI PCR · visible strikes</span><strong id="market-chain-change-pcr">—</strong></div>
                    <div class="market-stat"><span>Call OI · visible strikes</span><strong id="market-chain-call-oi">—</strong></div>
                    <div class="market-stat"><span>Put OI · visible strikes</span><strong id="market-chain-put-oi">—</strong></div>
                    <div class="market-stat"><span id="market-chain-call-change-label">Call OI change</span><strong id="market-chain-call-change">—</strong></div>
                    <div class="market-stat"><span id="market-chain-put-change-label">Put OI change</span><strong id="market-chain-put-change">—</strong></div>
                    <div class="market-stat"><span>Potential support · highest put OI</span><strong id="market-chain-support">—</strong></div>
                    <div class="market-stat"><span>Potential resistance · highest call OI</span><strong id="market-chain-resistance">—</strong></div>
                    <div class="market-stat"><span>Max pain · full expiry chain</span><strong id="market-chain-max-pain">—</strong></div>
                    <div class="market-stat"><span>Current OI quote coverage</span><strong id="market-chain-oi-coverage">—</strong></div>
                    <div class="market-stat"><span>Largest call addition · visible strikes</span><strong id="market-chain-call-addition">—</strong></div>
                    <div class="market-stat"><span>Largest call unwinding · visible strikes</span><strong id="market-chain-call-unwinding">—</strong></div>
                    <div class="market-stat"><span>Largest put addition · visible strikes</span><strong id="market-chain-put-addition">—</strong></div>
                    <div class="market-stat"><span>Largest put unwinding · visible strikes</span><strong id="market-chain-put-unwinding">—</strong></div>
                    <div class="market-stat" style="grid-column:1/-1"><span>Option-chain read · visible strikes only</span><strong id="market-chain-read">—</strong></div>
                    <div class="market-stat"><span>Five-minute bias · price/OI buildup</span><strong id="market-chain-short-bias">—</strong></div>
                    <div class="market-stat"><span>Market state · five-minute</span><strong id="market-chain-market-state">—</strong></div>
                    <div class="market-stat"><span>Five-minute CE / PE OI change</span><strong id="market-chain-five-minute-oi">—</strong></div>
                    <div class="market-stat"><span>ATM ± 5 strikes IV · estimated</span><strong id="market-chain-iv">—</strong></div>
                    <div class="market-stat"><span>Expiry-chain traded volume</span><strong id="market-chain-volume">—</strong></div>
                    <div class="market-stat"><span>Breakout confirmation</span><strong id="market-chain-breakout">—</strong></div>
                    <div class="market-stat"><span>Support / resistance shift</span><strong id="market-chain-level-shift">—</strong></div>
                    <div class="market-stat" style="grid-column:1/-1"><span>Five-minute CE / PE buildup classifications</span><strong id="market-chain-buildup">—</strong></div>
                    <div class="market-stat" style="grid-column:1/-1"><span>Combined price + volume + option-chain decision</span><strong id="market-condition-decision">NO TRADE</strong></div>
                    <div class="market-stat" style="grid-column:1/-1"><span>Market interpretation</span><strong id="market-condition-summary">Waiting for completed futures candles and comparable-session volume.</strong></div>
                    <div class="market-stat"><span>Price structure · 5m futures</span><strong id="market-condition-structure">—</strong></div>
                    <div class="market-stat"><span>Futures VWAP position</span><strong id="market-condition-vwap">—</strong></div>
                    <div class="market-stat"><span>Underlying 5m RVOL · same time</span><strong id="market-condition-rvol">—</strong></div>
                    <div class="market-stat"><span>Futures buildup · price + OI</span><strong id="market-condition-futures-buildup">—</strong></div>
                    <div class="market-stat"><span>Underlying completed-candle volume</span><strong id="market-condition-underlying-volume">—</strong></div>
                    <div class="market-stat"><span>Option interval volume · CE / PE</span><strong id="market-condition-option-volume">—</strong></div>
                    <div class="market-stat"><span>Option RVOL · comparable intervals</span><strong id="market-condition-option-rvol">—</strong></div>
                    <div class="market-stat"><span>Option interval volume PCR · 5m</span><strong id="market-condition-volume-pcr">—</strong></div>
                    <div class="market-stat"><span>Option volume imbalance · CE - PE</span><strong id="market-condition-volume-imbalance">—</strong></div>
                    <div class="market-stat"><span>Completed-candle breakout check</span><strong id="market-condition-breakout">—</strong></div>
                </div>
                <p class="market-note">Combined market conditions use the nearest listed futures contract, completed five-minute candles, futures VWAP, and same-time-of-day futures volume from prior sessions. RVOL at or above 1.5x is treated as strong and at or above 1.0x as active; at least three comparable sessions are required. The decision stays NO TRADE when required price, volume, VWAP, or option-position evidence is missing or conflicts. Option volume PCR is based on five-minute interval volume and is not directional on its own. Option-writing and buildup labels are positioning clues, not proof of trader intent. IV is a Black–Scholes estimate (6% risk-free rate, no dividends) if Angel One does not provide it. Backtest results evaluate recorded signals against later spot movement, not simulated trades or P&L. These are estimates, not predictions or trading advice.</p>
                <p class="market-note">The “prior snapshot” table columns compare against the previous 30-second quote refresh; the separate “5m” columns compare persisted five-minute samples. Samples are recorded only during configured NSE weekdays and market hours. Change-OI PCR and largest OI changes cover the selected strikes.</p>
                <div class="market-grid">
                    <article class="card">
                        <div class="section-head"><h2>Five-minute spot history</h2><span>Underlying price</span></div>
                        <svg id="market-chain-spot-chart" class="option-chart" viewBox="0 0 760 220" role="img" aria-label="Five-minute underlying spot history"></svg>
                        <div id="market-chain-spot-legend" class="chart-legend"></div>
                    </article>
                    <article class="card">
                        <div class="section-head"><h2>Futures RVOL history</h2><span>Same-time-of-day comparison</span></div>
                        <svg id="market-chain-rvol-chart" class="option-chart" viewBox="0 0 760 220" role="img" aria-label="Five-minute futures relative volume history"></svg>
                        <div id="market-chain-rvol-legend" class="chart-legend"></div>
                    </article>
                    <article class="card">
                        <div class="section-head"><h2>Full expiry PCR history</h2><span>Put OI / call OI</span></div>
                        <svg id="market-chain-pcr-chart" class="option-chart" viewBox="0 0 760 220" role="img" aria-label="Five-minute put-call ratio history"></svg>
                        <div id="market-chain-pcr-legend" class="chart-legend"></div>
                    </article>
                    <article class="card">
                        <div class="section-head"><h2>ATM implied-volatility history</h2><span>Estimated annualized IV</span></div>
                        <svg id="market-chain-iv-chart" class="option-chart" viewBox="0 0 760 220" role="img" aria-label="Five-minute implied-volatility history"></svg>
                        <div id="market-chain-iv-legend" class="chart-legend"></div>
                    </article>
                    <article class="card" style="grid-column:1/-1">
                        <div class="section-head"><h2>Call / put open-interest history</h2><span>Full listed expiry</span></div>
                        <svg id="market-chain-oi-chart" class="option-chart" viewBox="0 0 760 220" role="img" aria-label="Five-minute call and put open-interest history"></svg>
                        <div id="market-chain-oi-legend" class="chart-legend"></div>
                    </article>
                    <article class="card" style="grid-column:1/-1">
                        <div class="section-head"><h2>Call / put traded-volume history</h2><span>Cumulative expiry-chain volume</span></div>
                        <svg id="market-chain-volume-chart" class="option-chart" viewBox="0 0 760 220" role="img" aria-label="Five-minute call and put traded volume history"></svg>
                        <div id="market-chain-volume-legend" class="chart-legend"></div>
                    </article>
                </div>
                <div class="table-wrap">
                    <table><thead><tr><th>Call LTP</th><th>Call OI</th><th>Call change · prior close</th><th>Call change · prior snapshot</th><th>Call change · 5m</th><th>Call premium Δ · 5m</th><th>Call volume Δ · 5m</th><th>Call IV</th><th>Call buildup</th><th>Strike</th><th>Put LTP</th><th>Put OI</th><th>Put change · prior close</th><th>Put change · prior snapshot</th><th>Put change · 5m</th><th>Put premium Δ · 5m</th><th>Put volume Δ · 5m</th><th>Put IV</th><th>Put buildup</th></tr></thead>
                        <tbody id="market-chain-body"><tr><td class="empty-row" colspan="19">Load an option chain to see OI, max pain, and strike analysis.</td></tr></tbody>
                    </table>
                </div>
            </section>
            <section class="card" style="margin-top:16px">
                <div class="section-head"><h2>Historical OI signal evaluation</h2><span>Recorded snapshots only · no trade simulation</span></div>
                <div class="market-controls">
                    <label for="market-backtest-days" class="metric-label">Lookback</label>
                    <select id="market-backtest-days" class="sound-toggle" aria-label="Backtest lookback">
                        <option value="1">1 day</option>
                        <option value="7" selected>7 days</option>
                        <option value="30">30 days</option>
                        <option value="90">90 days</option>
                    </select>
                    <label for="market-backtest-horizon" class="metric-label">Outcome horizon</label>
                    <select id="market-backtest-horizon" class="sound-toggle" aria-label="Backtest outcome horizon">
                        <option value="5">5 minutes</option>
                        <option value="15" selected>15 minutes</option>
                        <option value="30">30 minutes</option>
                    </select>
                    <button id="market-backtest-run" class="monitor-btn on" type="button">Evaluate saved signals</button>
                    <span id="market-backtest-status" class="position-detail">Evaluation is unavailable until directional snapshots and later spot samples have been recorded.</span>
                </div>
                <div id="market-backtest-results" class="backtest-result" hidden>
                    <div class="market-stat"><span>Directional signals</span><strong id="market-backtest-signals">—</strong></div>
                    <div class="market-stat"><span>Evaluated / skipped</span><strong id="market-backtest-evaluated">—</strong></div>
                    <div class="market-stat"><span>Same-direction outcomes</span><strong id="market-backtest-accuracy">—</strong></div>
                    <div class="market-stat"><span>Average later spot change</span><strong id="market-backtest-average">—</strong></div>
                    <div class="market-stat"><span>Later up / down / flat</span><strong id="market-backtest-outcomes">—</strong></div>
                </div>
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
    const rsiDateFormat = new Intl.DateTimeFormat('en-IN', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        timeZone: 'Asia/Kolkata',
    });
    const rsiTimeFormat = new Intl.DateTimeFormat('en-IN', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: true,
        timeZone: 'Asia/Kolkata',
    });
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

    function rsiDate(value) {
        return value ? rsiDateFormat.format(new Date(value)) : '-';
    }

    function rsiTime(value) {
        return value ? rsiTimeFormat.format(new Date(value)) : '-';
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
        {
            name: 'screener',
            button: document.getElementById('screener-tab'),
            panel: document.getElementById('screener-dashboard'),
        },
        {
            name: 'fno-arbitrage',
            button: document.getElementById('fno-arbitrage-tab'),
            panel: document.getElementById('fno-arbitrage-dashboard'),
        },
        {
            name: 'rsi',
            button: document.getElementById('rsi-tab'),
            panel: document.getElementById('rsi-dashboard'),
        },
        {
            name: 'previous-day-break',
            button: document.getElementById('previous-day-break-tab'),
            panel: document.getElementById('previous-day-break-dashboard'),
        },
        {
            name: 'orb',
            button: document.getElementById('orb-tab'),
            panel: document.getElementById('orb-dashboard'),
        },
        {
            name: 'previous-period-break',
            button: document.getElementById('previous-period-break-tab'),
            panel: document.getElementById('previous-period-break-dashboard'),
        },
        {
            name: 'market',
            button: document.getElementById('market-tab'),
            panel: document.getElementById('market-dashboard'),
        },
        {
            name: 'option-chain',
            button: document.getElementById('option-chain-tab'),
            panel: document.getElementById('option-chain-dashboard'),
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
        tab.button.addEventListener('click', () => {
            selectDashboard(tab.name);
            if (tab.name === 'market') initializeMarketDashboard();
            if (tab.name === 'option-chain') initializeOptionChainDashboard();
            if (tab.name === 'rsi') initializeRsiDashboard();
            if (tab.name === 'fno-arbitrage') initializeFnoArbitrageDashboard();
            if (tab.name === 'previous-day-break') initializePreviousDayBreakDashboard();
            if (tab.name === 'orb') initializeOrbDashboard();
            if (tab.name === 'previous-period-break') initializePreviousPeriodBreakDashboard();
        });
        tab.button.addEventListener('keydown', (event) => {
            if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;

            event.preventDefault();
            const nextIndex = event.key === 'ArrowRight'
                ? (index + 1) % dashboardTabs.length
                : (index - 1 + dashboardTabs.length) % dashboardTabs.length;
            const nextTab = dashboardTabs[nextIndex];
            selectDashboard(nextTab.name);
            if (nextTab.name === 'market') initializeMarketDashboard();
            if (nextTab.name === 'option-chain') initializeOptionChainDashboard();
            if (nextTab.name === 'rsi') initializeRsiDashboard();
            if (nextTab.name === 'fno-arbitrage') initializeFnoArbitrageDashboard();
            if (nextTab.name === 'previous-day-break') initializePreviousDayBreakDashboard();
            if (nextTab.name === 'orb') initializeOrbDashboard();
            if (nextTab.name === 'previous-period-break') initializePreviousPeriodBreakDashboard();
            nextTab.button.focus();
        });
    });

    const rsiInstrument = document.getElementById('rsi-instrument');
    const rsiTimeframe = document.getElementById('rsi-timeframe');
    const rsiStartDate = document.getElementById('rsi-start-date');
    const rsiEndDate = document.getElementById('rsi-end-date');
    const rsiRun = document.getElementById('rsi-run');
    const rsiExport = document.getElementById('rsi-export');
    let rsiDashboardInitialized = false;

    async function initializeRsiDashboard() {
        if (rsiDashboardInitialized) return;

        const status = document.getElementById('rsi-status');
        status.textContent = 'Loading available indices and F&O stocks...';

        try {
            const response = await fetch('{{ route('rsi-backtest.instruments') }}', {
                headers: { Accept: 'application/json' },
            });
            const result = await response.json();

            if (!response.ok) {
                throw new Error(result.message || 'Could not load the instrument list.');
            }

            rsiInstrument.replaceChildren();

            for (const instrument of result.instruments) {
                const option = document.createElement('option');
                option.value = instrument.id;
                option.textContent = instrument.label;
                rsiInstrument.append(option);
            }

            if (result.instruments.length === 0) {
                throw new Error('No supported index or F&O stock instruments were found.');
            }

            rsiDashboardInitialized = true;
            rsiRun.disabled = false;
            status.textContent = `${result.instruments.length} indices and F&O stocks available.`;
        } catch (error) {
            rsiRun.disabled = true;
            status.textContent = error.message || 'Could not load the instrument list.';
            showToast(status.textContent, true);
        }
    }

    function updateRsiDateBounds() {
        const endDate = new Date(`${rsiEndDate.value}T00:00:00Z`);
        const startDate = new Date(`${rsiStartDate.value}T00:00:00Z`);
        const timeframe = rsiTimeframe.value;
        const factor = Number.parseInt(timeframe, 10);
        const maxDays = timeframe.endsWith('mo')
            ? (factor * 21 * 31) + 365
            : timeframe.endsWith('w')
                ? (factor * 21 * 7) + 365
                : timeframe.endsWith('m') || timeframe.endsWith('h')
                    ? 30
                    : 365;
        const differenceDays = Math.floor((endDate - startDate) / 86400000);

        if (differenceDays > maxDays) {
            startDate.setUTCDate(startDate.getUTCDate() - maxDays);
            rsiStartDate.value = startDate.toISOString().slice(0, 10);
        }

        rsiStartDate.max = rsiEndDate.value;
        rsiEndDate.min = rsiStartDate.value;
    }

    async function runRsiBacktest() {
        rsiRun.disabled = true;
        rsiRun.textContent = 'Loading candles...';
        rsiExport.href = '#';
        rsiExport.setAttribute('aria-disabled', 'true');
        document.getElementById('rsi-status').textContent = 'Fetching selected instrument candles...';

        const query = new URLSearchParams({
            instrument: rsiInstrument.value,
            timeframe: rsiTimeframe.value,
            start_date: rsiStartDate.value,
            end_date: rsiEndDate.value,
        });

        try {
            const response = await fetch(`{{ route('rsi-backtest') }}?${query.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            const result = await response.json();

            if (!response.ok) {
                throw new Error(result.message || 'Could not load RSI backtest data.');
            }

            const body = document.getElementById('rsi-results-body');

            if (result.entries.length === 0) {
                const message = result.rsi_ready
                    ? 'No long or short RSI trades found in this date range.'
                    : 'Not enough historical candles to calculate all three RSI values.';
                body.innerHTML = `<tr><td class="empty-row" colspan="15">${escapeHtml(message)}</td></tr>`;
            } else {
                body.innerHTML = result.entries.map((entry) => {
                    const status = entry.exit_reason === 'trailing_stop'
                        ? 'TRAILING STOP'
                        : entry.exit_reason === 'stop_loss'
                            ? 'STOP LOSS'
                            : entry.trailing_active ? 'TRAILING' : 'OPEN';

                    return `
                        <tr>
                            <td>${escapeHtml(entry.direction.toUpperCase())}</td>
                            <td>${escapeHtml(rsiDate(entry.entry_time))}</td>
                            <td>${escapeHtml(rsiTime(entry.entry_time))}</td>
                            <td>${escapeHtml(money(entry.entry_price))}</td>
                            <td>${escapeHtml(money(entry.initial_stop))}</td>
                            <td>${escapeHtml(money(entry.stop_loss))}</td>
                            <td>${escapeHtml(money(entry.target_price))}</td>
                            <td>${escapeHtml(rsiDate(entry.exit_time))}</td>
                            <td>${escapeHtml(rsiTime(entry.exit_time))}</td>
                            <td>${escapeHtml(entry.exit_price === null ? '-' : money(entry.exit_price))}</td>
                            <td>${escapeHtml(status)}</td>
                            <td>${escapeHtml(entry.points === null ? '-' : Number(entry.points).toFixed(2))}</td>
                            <td>${escapeHtml(Number(entry.rsi_7).toFixed(2))}</td>
                            <td>${escapeHtml(Number(entry.rsi_14).toFixed(2))}</td>
                            <td>${escapeHtml(Number(entry.rsi_21).toFixed(2))}</td>
                        </tr>
                    `;
                }).join('');
            }

            document.getElementById('rsi-status').textContent =
                `${result.entries.length} trades · ${result.candles_count} completed candles · ${result.instrument} · ${result.timeframe_label}`;
            rsiExport.href = `{{ route('rsi-backtest.export') }}?${query.toString()}`;
            rsiExport.setAttribute('aria-disabled', 'false');
        } catch (error) {
            document.getElementById('rsi-results-body').innerHTML =
                `<tr><td class="empty-row" colspan="15">${escapeHtml(error.message || 'Could not load RSI backtest data.')}</td></tr>`;
            document.getElementById('rsi-status').textContent = 'RSI backtest failed.';
            showToast(error.message || 'Could not load RSI backtest data.', true);
        } finally {
            rsiRun.disabled = false;
            rsiRun.textContent = 'Run RSI backtest';
        }
    }

    rsiRun.addEventListener('click', runRsiBacktest);
    rsiTimeframe.addEventListener('change', updateRsiDateBounds);
    rsiStartDate.addEventListener('change', updateRsiDateBounds);
    rsiEndDate.addEventListener('change', updateRsiDateBounds);
    rsiExport.addEventListener('click', (event) => {
        if (rsiExport.getAttribute('aria-disabled') === 'true') {
            event.preventDefault();
        }
    });

    const previousDayBreakInstrument = document.getElementById('previous-day-break-instrument');
    const previousDayBreakTimeframe = document.getElementById('previous-day-break-timeframe');
    const previousDayBreakStartDate = document.getElementById('previous-day-break-start-date');
    const previousDayBreakEndDate = document.getElementById('previous-day-break-end-date');
    const previousDayBreakRun = document.getElementById('previous-day-break-run');
    const previousDayBreakExport = document.getElementById('previous-day-break-export');
    let previousDayBreakDashboardInitialized = false;

    async function initializePreviousDayBreakDashboard() {
        if (previousDayBreakDashboardInitialized) return;

        const status = document.getElementById('previous-day-break-status');
        status.textContent = 'Loading available indices and F&O stocks...';

        try {
            const response = await fetch('{{ route('previous-day-break.instruments') }}', {
                headers: { Accept: 'application/json' },
            });
            const result = await response.json();

            if (!response.ok) {
                throw new Error(result.message || 'Could not load the instrument list.');
            }

            previousDayBreakInstrument.replaceChildren();

            for (const instrument of result.instruments) {
                const option = document.createElement('option');
                option.value = instrument.id;
                option.textContent = instrument.label;
                previousDayBreakInstrument.append(option);
            }

            if (result.instruments.length === 0) {
                throw new Error('No supported index or F&O stock instruments were found.');
            }

            previousDayBreakDashboardInitialized = true;
            previousDayBreakRun.disabled = false;
            status.textContent = `${result.instruments.length} indices and F&O stocks available.`;
        } catch (error) {
            previousDayBreakRun.disabled = true;
            status.textContent = error.message || 'Could not load the instrument list.';
            showToast(status.textContent, true);
        }
    }

    function updatePreviousDayBreakDateBounds() {
        const endDate = new Date(`${previousDayBreakEndDate.value}T00:00:00Z`);
        const startDate = new Date(`${previousDayBreakStartDate.value}T00:00:00Z`);
        const differenceDays = Math.floor((endDate - startDate) / 86400000);

        if (differenceDays > 30) {
            startDate.setUTCDate(startDate.getUTCDate() - 30);
            previousDayBreakStartDate.value = startDate.toISOString().slice(0, 10);
        }

        previousDayBreakStartDate.max = previousDayBreakEndDate.value;
        previousDayBreakEndDate.min = previousDayBreakStartDate.value;
    }

    async function runPreviousDayBreakBacktest() {
        previousDayBreakRun.disabled = true;
        previousDayBreakRun.textContent = 'Loading candles...';
        previousDayBreakExport.href = '#';
        previousDayBreakExport.setAttribute('aria-disabled', 'true');
        document.getElementById('previous-day-break-status').textContent = 'Fetching selected instrument candles...';

        const query = new URLSearchParams({
            instrument: previousDayBreakInstrument.value,
            timeframe: previousDayBreakTimeframe.value,
            start_date: previousDayBreakStartDate.value,
            end_date: previousDayBreakEndDate.value,
        });

        try {
            const response = await fetch(`{{ route('previous-day-break') }}?${query.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            const result = await response.json();

            if (!response.ok) {
                throw new Error(result.message || 'Could not load previous-day-break data.');
            }

            const body = document.getElementById('previous-day-break-results-body');

            if (result.entries.length === 0) {
                body.innerHTML = '<tr><td class="empty-row" colspan="17">No confirmed breakouts found in this date range.</td></tr>';
            } else {
                body.innerHTML = result.entries.map((entry) => `
                    <tr>
                        <td>${escapeHtml(entry.direction.toUpperCase())}</td>
                        <td>${escapeHtml(rsiDate(entry.entry_time))}</td>
                        <td>${escapeHtml(rsiTime(entry.entry_time))}</td>
                        <td>${escapeHtml(money(entry.entry_price))}</td>
                        <td>${escapeHtml(money(entry.previous_day_level))}</td>
                        <td>${escapeHtml(entry.stop_price === null ? '-' : money(entry.stop_price))}</td>
                        <td>${escapeHtml(entry.risk_points === null ? '-' : Number(entry.risk_points).toFixed(2))}</td>
                        <td>${escapeHtml(entry.exit_stop_price === null ? '-' : money(entry.exit_stop_price))}</td>
                        <td>${escapeHtml(entry.favourable_points === null ? '-' : Number(entry.favourable_points).toFixed(2))}</td>
                        <td>${escapeHtml(entry.max_rr_achieved === null ? '-' : `${Number(entry.max_rr_achieved).toFixed(2)}R`)}</td>
                        <td>${escapeHtml(entry.highest_whole_rr === null ? '-' : `${entry.highest_whole_rr}R`)}</td>
                        <td>${escapeHtml(rsiDate(entry.exit_time))}</td>
                        <td>${escapeHtml(rsiTime(entry.exit_time))}</td>
                        <td>${escapeHtml(entry.exit_price === null ? '-' : money(entry.exit_price))}</td>
                        <td>${escapeHtml(entry.exit_reason || '-')}</td>
                        <td>${escapeHtml(entry.points === null ? '-' : Number(entry.points).toFixed(2))}</td>
                        <td>${escapeHtml(entry.status.replaceAll('_', ' ').toUpperCase())}</td>
                    </tr>
                `).join('');
            }

            document.getElementById('previous-day-break-status').textContent =
                `${result.entries.length} trades · ${result.candles_count} completed candles · ${result.instrument} · ${result.timeframe_label}`;
            previousDayBreakExport.href = `{{ route('previous-day-break.export') }}?${query.toString()}`;
            previousDayBreakExport.setAttribute('aria-disabled', 'false');
        } catch (error) {
            document.getElementById('previous-day-break-results-body').innerHTML =
                `<tr><td class="empty-row" colspan="17">${escapeHtml(error.message || 'Could not load previous-day-break data.')}</td></tr>`;
            document.getElementById('previous-day-break-status').textContent = 'Previous day break backtest failed.';
            showToast(error.message || 'Could not load previous-day-break data.', true);
        } finally {
            previousDayBreakRun.disabled = false;
            previousDayBreakRun.textContent = 'Run breakout backtest';
        }
    }

    previousDayBreakRun.addEventListener('click', runPreviousDayBreakBacktest);
    previousDayBreakStartDate.addEventListener('change', updatePreviousDayBreakDateBounds);
    previousDayBreakEndDate.addEventListener('change', updatePreviousDayBreakDateBounds);
    previousDayBreakExport.addEventListener('click', (event) => {
        if (previousDayBreakExport.getAttribute('aria-disabled') === 'true') {
            event.preventDefault();
        }
    });

    const orbInstrument = document.getElementById('orb-instrument');
    const orbTimeframe = document.getElementById('orb-timeframe');
    const orbStartDate = document.getElementById('orb-start-date');
    const orbEndDate = document.getElementById('orb-end-date');
    const orbRun = document.getElementById('orb-run');
    const orbExport = document.getElementById('orb-export');
    let orbDashboardInitialized = false;

    async function initializeOrbDashboard() {
        if (orbDashboardInitialized) return;

        const status = document.getElementById('orb-status');
        status.textContent = 'Loading available indices and F&O stocks...';

        try {
            const response = await fetch('{{ route('previous-day-break.instruments') }}', {
                headers: { Accept: 'application/json' },
            });
            const result = await response.json();

            if (!response.ok) {
                throw new Error(result.message || 'Could not load the instrument list.');
            }

            orbInstrument.replaceChildren();

            for (const instrument of result.instruments) {
                const option = document.createElement('option');
                option.value = instrument.id;
                option.textContent = instrument.label;
                orbInstrument.append(option);
            }

            if (result.instruments.length === 0) {
                throw new Error('No supported index or F&O stock instruments were found.');
            }

            orbDashboardInitialized = true;
            orbRun.disabled = false;
            status.textContent = `${result.instruments.length} indices and F&O stocks available.`;
        } catch (error) {
            orbRun.disabled = true;
            status.textContent = error.message || 'Could not load the instrument list.';
            showToast(status.textContent, true);
        }
    }

    function updateOrbDateBounds() {
        const endDate = new Date(`${orbEndDate.value}T00:00:00Z`);
        const startDate = new Date(`${orbStartDate.value}T00:00:00Z`);
        const differenceDays = Math.floor((endDate - startDate) / 86400000);

        if (differenceDays > 30) {
            startDate.setTime(endDate.getTime());
            startDate.setUTCDate(startDate.getUTCDate() - 30);
            orbStartDate.value = startDate.toISOString().slice(0, 10);
        }

        orbStartDate.max = orbEndDate.value;
        orbEndDate.min = orbStartDate.value;
    }

    async function runOrbBacktest() {
        orbRun.disabled = true;
        orbRun.textContent = 'Loading candles...';
        orbExport.href = '#';
        orbExport.setAttribute('aria-disabled', 'true');
        document.getElementById('orb-status').textContent = 'Fetching selected instrument candles...';

        const query = new URLSearchParams({
            instrument: orbInstrument.value,
            timeframe: orbTimeframe.value,
            start_date: orbStartDate.value,
            end_date: orbEndDate.value,
        });

        try {
            const response = await fetch(`{{ route('orb-backtest') }}?${query.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            const result = await response.json();

            if (!response.ok) {
                throw new Error(result.message || 'Could not load ORB backtest data.');
            }

            const body = document.getElementById('orb-results-body');

            if (result.entries.length === 0) {
                body.innerHTML = '<tr><td class="empty-row" colspan="17">No confirmed opening-range breakouts found in this date range.</td></tr>';
            } else {
                body.innerHTML = result.entries.map((entry) => `
                    <tr>
                        <td>${escapeHtml(entry.direction.toUpperCase())}</td>
                        <td>${escapeHtml(rsiDate(entry.entry_time))}</td>
                        <td>${escapeHtml(rsiTime(entry.entry_time))}</td>
                        <td>${escapeHtml(money(entry.entry_price))}</td>
                        <td>${escapeHtml(money(entry.opening_range_level))}</td>
                        <td>${escapeHtml(entry.stop_price === null ? '-' : money(entry.stop_price))}</td>
                        <td>${escapeHtml(entry.risk_points === null ? '-' : Number(entry.risk_points).toFixed(2))}</td>
                        <td>${escapeHtml(entry.exit_stop_price === null ? '-' : money(entry.exit_stop_price))}</td>
                        <td>${escapeHtml(entry.favourable_points === null ? '-' : Number(entry.favourable_points).toFixed(2))}</td>
                        <td>${escapeHtml(entry.max_rr_achieved === null ? '-' : `${Number(entry.max_rr_achieved).toFixed(2)}R`)}</td>
                        <td>${escapeHtml(entry.highest_whole_rr === null ? '-' : `${entry.highest_whole_rr}R`)}</td>
                        <td>${escapeHtml(rsiDate(entry.exit_time))}</td>
                        <td>${escapeHtml(rsiTime(entry.exit_time))}</td>
                        <td>${escapeHtml(entry.exit_price === null ? '-' : money(entry.exit_price))}</td>
                        <td>${escapeHtml(entry.exit_reason || '-')}</td>
                        <td>${escapeHtml(entry.points === null ? '-' : Number(entry.points).toFixed(2))}</td>
                        <td>${escapeHtml(entry.status.replaceAll('_', ' ').toUpperCase())}</td>
                    </tr>
                `).join('');
            }

            document.getElementById('orb-status').textContent =
                `${result.entries.length} trades · ${result.candles_count} completed candles · ${result.instrument} · ${result.timeframe_label} opening range`;
            orbExport.href = `{{ route('orb-backtest.export') }}?${query.toString()}`;
            orbExport.setAttribute('aria-disabled', 'false');
        } catch (error) {
            document.getElementById('orb-results-body').innerHTML =
                `<tr><td class="empty-row" colspan="17">${escapeHtml(error.message || 'Could not load ORB backtest data.')}</td></tr>`;
            document.getElementById('orb-status').textContent = 'Opening range breakout backtest failed.';
            showToast(error.message || 'Could not load ORB backtest data.', true);
        } finally {
            orbRun.disabled = false;
            orbRun.textContent = 'Run ORB backtest';
        }
    }

    orbRun.addEventListener('click', runOrbBacktest);
    orbStartDate.addEventListener('change', updateOrbDateBounds);
    orbEndDate.addEventListener('change', updateOrbDateBounds);
    orbExport.addEventListener('click', (event) => {
        if (orbExport.getAttribute('aria-disabled') === 'true') {
            event.preventDefault();
        }
    });

    const previousPeriodBreakPeriod = document.getElementById('previous-period-break-period');
    const previousPeriodBreakInstrument = document.getElementById('previous-period-break-instrument');
    const previousPeriodBreakTimeframe = document.getElementById('previous-period-break-timeframe');
    const previousPeriodBreakStartDate = document.getElementById('previous-period-break-start-date');
    const previousPeriodBreakEndDate = document.getElementById('previous-period-break-end-date');
    const previousPeriodBreakRun = document.getElementById('previous-period-break-run');
    const previousPeriodBreakExport = document.getElementById('previous-period-break-export');
    let previousPeriodBreakDashboardInitialized = false;

    async function initializePreviousPeriodBreakDashboard() {
        if (previousPeriodBreakDashboardInitialized) return;

        const status = document.getElementById('previous-period-break-status');
        status.textContent = 'Loading available indices and F&O stocks...';

        try {
            const response = await fetch('{{ route('previous-day-break.instruments') }}', {
                headers: { Accept: 'application/json' },
            });
            const result = await response.json();

            if (!response.ok) {
                throw new Error(result.message || 'Could not load the instrument list.');
            }

            previousPeriodBreakInstrument.replaceChildren();

            for (const instrument of result.instruments) {
                const option = document.createElement('option');
                option.value = instrument.id;
                option.textContent = instrument.label;
                previousPeriodBreakInstrument.append(option);
            }

            if (result.instruments.length === 0) {
                throw new Error('No supported index or F&O stock instruments were found.');
            }

            previousPeriodBreakDashboardInitialized = true;
            previousPeriodBreakRun.disabled = false;
            status.textContent = `${result.instruments.length} indices and F&O stocks available.`;
        } catch (error) {
            previousPeriodBreakRun.disabled = true;
            status.textContent = error.message || 'Could not load the instrument list.';
            showToast(status.textContent, true);
        }
    }

    function updatePreviousPeriodBreakDateBounds() {
        previousPeriodBreakStartDate.max = previousPeriodBreakEndDate.value;
        previousPeriodBreakEndDate.min = previousPeriodBreakStartDate.value;
    }

    async function runPreviousPeriodBreakBacktest() {
        previousPeriodBreakRun.disabled = true;
        previousPeriodBreakRun.textContent = 'Loading candles...';
        previousPeriodBreakExport.href = '#';
        previousPeriodBreakExport.setAttribute('aria-disabled', 'true');
        document.getElementById('previous-period-break-status').textContent = 'Fetching selected instrument candles...';

        const query = new URLSearchParams({
            period: previousPeriodBreakPeriod.value,
            instrument: previousPeriodBreakInstrument.value,
            timeframe: previousPeriodBreakTimeframe.value,
            start_date: previousPeriodBreakStartDate.value,
            end_date: previousPeriodBreakEndDate.value,
        });

        try {
            const response = await fetch(`{{ route('previous-period-break') }}?${query.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            const result = await response.json();

            if (!response.ok) {
                throw new Error(result.message || 'Could not load previous-period-break data.');
            }

            const body = document.getElementById('previous-period-break-results-body');

            if (result.entries.length === 0) {
                body.innerHTML = '<tr><td class="empty-row" colspan="17">No confirmed breakouts found in this date range.</td></tr>';
            } else {
                body.innerHTML = result.entries.map((entry) => `
                    <tr>
                        <td>${escapeHtml(entry.direction.toUpperCase())}</td>
                        <td>${escapeHtml(rsiDate(entry.entry_time))}</td>
                        <td>${escapeHtml(rsiTime(entry.entry_time))}</td>
                        <td>${escapeHtml(money(entry.entry_price))}</td>
                        <td>${escapeHtml(money(entry.previous_period_level))}</td>
                        <td>${escapeHtml(entry.stop_price === null ? '-' : money(entry.stop_price))}</td>
                        <td>${escapeHtml(entry.risk_points === null ? '-' : Number(entry.risk_points).toFixed(2))}</td>
                        <td>${escapeHtml(entry.exit_stop_price === null ? '-' : money(entry.exit_stop_price))}</td>
                        <td>${escapeHtml(entry.favourable_points === null ? '-' : Number(entry.favourable_points).toFixed(2))}</td>
                        <td>${escapeHtml(entry.max_rr_achieved === null ? '-' : `${Number(entry.max_rr_achieved).toFixed(2)}R`)}</td>
                        <td>${escapeHtml(entry.highest_whole_rr === null ? '-' : `${entry.highest_whole_rr}R`)}</td>
                        <td>${escapeHtml(rsiDate(entry.exit_time))}</td>
                        <td>${escapeHtml(rsiTime(entry.exit_time))}</td>
                        <td>${escapeHtml(entry.exit_price === null ? '-' : money(entry.exit_price))}</td>
                        <td>${escapeHtml(entry.exit_reason || '-')}</td>
                        <td>${escapeHtml(entry.points === null ? '-' : Number(entry.points).toFixed(2))}</td>
                        <td>${escapeHtml(entry.status.replaceAll('_', ' ').toUpperCase())}</td>
                    </tr>
                `).join('');
            }

            const periodLabel = result.period === 'week' ? 'previous week' : 'previous month';
            document.getElementById('previous-period-break-status').textContent =
                `${result.entries.length} trades · ${result.candles_count} completed candles · ${result.instrument} · ${result.timeframe_label} · ${periodLabel}`;
            previousPeriodBreakExport.href = `{{ route('previous-period-break.export') }}?${query.toString()}`;
            previousPeriodBreakExport.setAttribute('aria-disabled', 'false');
        } catch (error) {
            document.getElementById('previous-period-break-results-body').innerHTML =
                `<tr><td class="empty-row" colspan="17">${escapeHtml(error.message || 'Could not load previous-period-break data.')}</td></tr>`;
            document.getElementById('previous-period-break-status').textContent = 'Previous week/month break backtest failed.';
            showToast(error.message || 'Could not load previous-period-break data.', true);
        } finally {
            previousPeriodBreakRun.disabled = false;
            previousPeriodBreakRun.textContent = 'Run breakout backtest';
        }
    }

    previousPeriodBreakRun.addEventListener('click', runPreviousPeriodBreakBacktest);
    previousPeriodBreakStartDate.addEventListener('change', updatePreviousPeriodBreakDateBounds);
    previousPeriodBreakEndDate.addEventListener('change', updatePreviousPeriodBreakDateBounds);
    previousPeriodBreakExport.addEventListener('click', (event) => {
        if (previousPeriodBreakExport.getAttribute('aria-disabled') === 'true') {
            event.preventDefault();
        }
    });

    const screenerTimeframe = document.getElementById('stock-screener-timeframe');
    const screenerRun = document.getElementById('stock-screener-run');
    const screenerCsv = document.getElementById('stock-screener-csv');
    let marketDashboardInitialized = false;
    let optionChainDashboardInitialized = false;
    let optionChainRefreshTimer = null;
    let lastOptionChainSelection = null;

    function updateScreenerCsvLink() {
        screenerCsv.href = `/dashboard/stock-screener.csv?timeframe=${encodeURIComponent(screenerTimeframe.value)}&limit=100`;
    }

    async function runStockScreener() {
        updateScreenerCsvLink();
        screenerRun.disabled = true;
        screenerRun.textContent = 'Scanning NSE stocks...';
        document.getElementById('stock-screener-status').textContent = 'Loading all NSE equity instruments and candle history';
        document.getElementById('stock-screener-body').innerHTML = '<tr><td class="empty-row" colspan="7">Scanning. This may take several minutes.</td></tr>';

        try {
            const response = await fetch(`/dashboard/stock-screener?timeframe=${encodeURIComponent(screenerTimeframe.value)}&limit=100`);
            const data = await response.json();

            if (!response.ok) {
                throw new Error(data.message || 'Unable to run the stock screener.');
            }

            document.getElementById('stock-screener-status').textContent =
                `${data.scanned} stocks scanned · ${data.matches.length} momentum matches · ${data.errors} data errors${data.status === 'rate_limited' ? ' · API rate limit reached' : ''}`;
            document.getElementById('stock-screener-body').innerHTML = data.matches.length
                ? data.matches.map((stock) => `<tr>
                    <td><strong>${escapeHtml(stock.symbol)}</strong></td>
                    <td>${escapeHtml(money(stock.close))}</td>
                    <td class="${Number(stock.momentum_pct) >= 0 ? 'positive' : 'negative'}">${Number(stock.momentum_pct).toFixed(2)}%</td>
                    <td>${Number(stock.volatility_pct).toFixed(2)}%</td>
                    <td>${Number(stock.volume_ratio).toFixed(2)}x</td>
                    <td class="${stock.supertrend === 'bullish' ? 'positive' : stock.supertrend === 'bearish' ? 'negative' : 'muted'}">${escapeHtml(stock.supertrend.toUpperCase())}</td>
                    <td><strong>${Number(stock.score).toFixed(2)}</strong></td>
                </tr>`).join('')
                : '<tr><td class="empty-row" colspan="7">No stocks met the volatility and momentum thresholds.</td></tr>';
        } catch (error) {
            document.getElementById('stock-screener-status').textContent = 'Scan failed';
            document.getElementById('stock-screener-body').innerHTML = `<tr><td class="empty-row" colspan="7">${escapeHtml(error.message)}</td></tr>`;
        } finally {
            screenerRun.disabled = false;
            screenerRun.textContent = 'Scan NSE stocks';
        }
    }

    screenerTimeframe.addEventListener('change', updateScreenerCsvLink);
    screenerRun.addEventListener('click', runStockScreener);

    const fnoArbitrageRun = document.getElementById('fno-arbitrage-run');
    const fnoArbitrageThreshold = document.getElementById('fno-arbitrage-threshold-select');
    const fnoArbitrageExpiry = document.getElementById('fno-arbitrage-expiry-select');
    const fnoArbitrageAlertToggle = document.getElementById('fno-arbitrage-alert-toggle');
    let fnoArbitrageInitialized = false;
    let fnoArbitrageRefreshTimer = null;
    let fnoArbitrageScanInProgress = false;
    const alertedFnoOpportunities = new Set();

    async function runFnoArbitrageScanner() {
        if (fnoArbitrageScanInProgress) return;

        fnoArbitrageScanInProgress = true;
        fnoArbitrageRun.disabled = true;
        fnoArbitrageRun.textContent = 'Scanning...';
        document.getElementById('fno-arbitrage-list-status').textContent = 'Fetching spot and futures quotes from Angel One';

        try {
            const threshold = encodeURIComponent(fnoArbitrageThreshold.value);
            const expiryCount = encodeURIComponent(fnoArbitrageExpiry.value);
            const response = await fetch(`/dashboard/fno-arbitrage?threshold=${threshold}&expiry_count=${expiryCount}`);
            const data = await response.json();

            if (!response.ok) {
                throw new Error(data.message || 'Unable to scan F&O arbitrage opportunities.');
            }

            const matches = Array.isArray(data.matches) ? data.matches : [];
            document.getElementById('fno-arbitrage-scanned').textContent = String(data.scanned ?? 0);
            document.getElementById('fno-arbitrage-count').textContent = String(matches.length);
            document.getElementById('fno-arbitrage-threshold').textContent =
                `Above ${Number(data.threshold_percent ?? fnoArbitrageThreshold.value).toFixed(2)}% cash-futures difference`;
            document.getElementById('fno-arbitrage-list-status').textContent =
                `${matches.length} opportunities · ${data.errors ?? 0} quote errors${data.rate_limited ? ' · Angel One rate limit active' : ''}`;

            if (matches.length) {
                const highest = matches.reduce((best, match) =>
                    Math.abs(Number(match.difference_pct)) > Math.abs(Number(best.difference_pct)) ? match : best,
                matches[0]);
                document.getElementById('fno-arbitrage-highest').textContent =
                    `${Number(highest.difference_pct).toFixed(2)}%`;
                document.getElementById('fno-arbitrage-symbol').textContent =
                    `${highest.symbol} · ${highest.expiry}`;
            } else {
                document.getElementById('fno-arbitrage-highest').textContent = '—';
                document.getElementById('fno-arbitrage-symbol').textContent = 'No qualifying basis';
            }

            const sampledAt = data.sampled_at ? new Date(data.sampled_at) : null;
            document.getElementById('fno-arbitrage-sampled').textContent =
                sampledAt && !Number.isNaN(sampledAt.getTime()) ? sampledAt.toLocaleTimeString() : '—';
            document.getElementById('fno-arbitrage-status').textContent =
                data.rate_limited ? 'Angel One rate limit active' : 'Auto-refresh every 30 seconds';

            document.getElementById('fno-arbitrage-body').innerHTML = matches.length
                ? matches.map((match) => {
                    const annualized = Number(match.annualized_basis_pct);
                    const difference = Number(match.difference_pct);
                    return `<tr>
                        <td><strong>${escapeHtml(match.symbol)}</strong></td>
                        <td>${escapeHtml(money(match.spot_price))}</td>
                        <td>${escapeHtml(match.expiry)} · ${Number(match.days_to_expiry)}d</td>
                        <td>${escapeHtml(money(match.future_price))}</td>
                        <td class="${Number(match.basis_inr) >= 0 ? 'positive' : 'negative'}">${Number(match.basis_inr) >= 0 ? '+' : ''}${Number(match.basis_inr).toFixed(2)}</td>
                        <td class="${difference >= 0 ? 'positive' : 'negative'}"><strong>${difference >= 0 ? '+' : ''}${difference.toFixed(2)}%</strong></td>
                        <td class="${annualized >= 0 ? 'positive' : 'negative'}"><strong>${annualized >= 0 ? '+' : ''}${annualized.toFixed(2)}%</strong></td>
                        <td>${escapeHtml(match.suggestion)}</td>
                    </tr>`;
                }).join('')
                : '<tr><td class="empty-row" colspan="8">No F&amp;O stocks are above the selected cash-futures difference threshold.</td></tr>';

            if (fnoArbitrageAlertToggle.checked) {
                matches.slice(0, 5).forEach((match) => {
                    const alertKey = `${match.symbol}|${match.expiry}|${match.difference_pct}`;
                    if (!alertedFnoOpportunities.has(alertKey)) {
                        alertedFnoOpportunities.add(alertKey);
                        showToast(
                            `${match.symbol}: ${Number(match.difference_pct).toFixed(2)}% cash-futures difference · ${match.expiry}`,
                            false,
                        );
                    }
                });
            }
        } catch (error) {
            document.getElementById('fno-arbitrage-list-status').textContent = 'Scan failed';
            document.getElementById('fno-arbitrage-status').textContent = escapeHtml(error.message);
            document.getElementById('fno-arbitrage-body').innerHTML =
                `<tr><td class="empty-row" colspan="8">${escapeHtml(error.message)}</td></tr>`;
        } finally {
            fnoArbitrageScanInProgress = false;
            fnoArbitrageRun.disabled = false;
            fnoArbitrageRun.textContent = 'Refresh scanner';
        }
    }

    function initializeFnoArbitrageDashboard() {
        if (!fnoArbitrageInitialized) {
            fnoArbitrageInitialized = true;
            runFnoArbitrageScanner();
        }

        if (fnoArbitrageRefreshTimer !== null) {
            clearInterval(fnoArbitrageRefreshTimer);
        }

        fnoArbitrageRefreshTimer = setInterval(() => {
            if (activeDashboard === 'fno-arbitrage') {
                runFnoArbitrageScanner();
            }
        }, 30000);
    }

    fnoArbitrageRun.addEventListener('click', runFnoArbitrageScanner);
    fnoArbitrageThreshold.addEventListener('change', runFnoArbitrageScanner);
    fnoArbitrageExpiry.addEventListener('change', runFnoArbitrageScanner);

    function formatOi(value) {
        return value === null || value === undefined || !Number.isFinite(Number(value))
            ? '—'
            : Number(value).toLocaleString('en-IN', { maximumFractionDigits: 0 });
    }

    function formatOiChange(value) {
        const formatted = formatOi(value);
        return formatted !== '—' && Number(value) > 0 ? `+${formatted}` : formatted;
    }

    function renderOptionChart(chartId, legendId, snapshots, series) {
        const svg = document.getElementById(chartId);
        const legend = document.getElementById(legendId);
        const width = 760;
        const height = 220;
        const padding = { top: 12, right: 18, bottom: 34, left: 62 };
        const plotWidth = width - padding.left - padding.right;
        const plotHeight = height - padding.top - padding.bottom;
        const chartValue = (snapshot, key) => snapshot[key] === null || snapshot[key] === undefined
            ? null
            : Number(snapshot[key]);
        const values = series.flatMap((item) => snapshots
            .map((snapshot) => chartValue(snapshot, item.key))
            .filter((value) => value !== null && Number.isFinite(value)));

        legend.innerHTML = series.map((item) => `<span class="chart-key"><i class="chart-swatch" style="background:${item.color}"></i>${escapeHtml(item.label)}</span>`).join('');

        if (!snapshots.length || !values.length) {
            svg.innerHTML = '<text x="380" y="110" text-anchor="middle">No five-minute samples yet. Keep this tab open during market hours.</text>';
            return;
        }

        let minimum = Math.min(...values);
        let maximum = Math.max(...values);

        if (minimum === maximum) {
            const paddingValue = Math.abs(minimum) * 0.05 || 1;
            minimum -= paddingValue;
            maximum += paddingValue;
        }

        const xPosition = (index) => padding.left + (snapshots.length === 1 ? plotWidth / 2 : (index / (snapshots.length - 1)) * plotWidth);
        const yPosition = (value) => padding.top + ((maximum - value) / (maximum - minimum)) * plotHeight;
        const grid = [0, 1, 2, 3].map((step) => {
            const y = padding.top + (plotHeight / 3) * step;
            const value = maximum - ((maximum - minimum) / 3) * step;
            return `<line x1="${padding.left}" y1="${y}" x2="${width - padding.right}" y2="${y}" stroke="#e8eeea"/><text x="${padding.left - 8}" y="${y + 4}" text-anchor="end">${escapeHtml(value.toLocaleString('en-IN', { maximumFractionDigits: 2 }))}</text>`;
        }).join('');
        const paths = series.map((item) => {
            const points = snapshots.map((snapshot, index) => {
                const value = chartValue(snapshot, item.key);
                return value !== null && Number.isFinite(value) ? `${xPosition(index)},${yPosition(value)}` : null;
            }).filter(Boolean);

            return points.length > 1
                ? `<polyline points="${points.join(' ')}" fill="none" stroke="${item.color}" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>`
                : '';
        }).join('');
        const labelIndexes = [...new Set([0, Math.floor((snapshots.length - 1) / 2), snapshots.length - 1])];
        const labels = labelIndexes.map((index) => {
            const timestamp = new Date(snapshots[index].sampled_at);
            const label = Number.isNaN(timestamp.getTime())
                ? ''
                : timestamp.toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' });
            return `<text x="${xPosition(index)}" y="${height - 8}" text-anchor="middle">${escapeHtml(label)}</text>`;
        }).join('');

        svg.innerHTML = `${grid}${paths}${labels}`;
    }

    function formatDirection(value) {
        return String(value || '—').replaceAll('_', ' ').toUpperCase();
    }

    async function loadOptionHistory() {
        const status = document.getElementById('market-history-status');
        const underlying = document.getElementById('market-underlying').value;
        const expiry = document.getElementById('market-expiry').value;

        if (!underlying || !expiry) return;

        status.textContent = 'Loading saved five-minute samples...';

        try {
            const days = document.getElementById('market-history-days').value;
            const query = new URLSearchParams({ underlying, expiry, days });
            const response = await fetch(`{{ route('market-intelligence.option-chain.history') }}?${query.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            const data = await response.json();

            if (!response.ok) throw new Error(data.message || 'Unable to load saved option-chain history.');

            const snapshots = data.snapshots || [];
            renderOptionChart('market-chain-spot-chart', 'market-chain-spot-legend', snapshots, [
                { key: 'spot', label: 'Spot', color: '#176348' },
                { key: 'underlying_close', label: 'Futures close', color: '#2878b5' },
                { key: 'underlying_vwap', label: 'Futures VWAP', color: '#8a5bb5' },
            ]);
            renderOptionChart('market-chain-rvol-chart', 'market-chain-rvol-legend', snapshots, [
                { key: 'underlying_rvol', label: 'Futures RVOL', color: '#d38a26' },
            ]);
            renderOptionChart('market-chain-pcr-chart', 'market-chain-pcr-legend', snapshots, [
                { key: 'pcr', label: 'PCR', color: '#2878b5' },
            ]);
            renderOptionChart('market-chain-iv-chart', 'market-chain-iv-legend', snapshots, [
                { key: 'average_atm_iv', label: 'Estimated IV %', color: '#8a5bb5' },
            ]);
            renderOptionChart('market-chain-oi-chart', 'market-chain-oi-legend', snapshots, [
                { key: 'call_oi', label: 'Call OI', color: '#bf514d' },
                { key: 'put_oi', label: 'Put OI', color: '#23966a' },
            ]);
            renderOptionChart('market-chain-volume-chart', 'market-chain-volume-legend', snapshots, [
                { key: 'call_volume', label: 'Call volume', color: '#bf514d' },
                { key: 'put_volume', label: 'Put volume', color: '#23966a' },
            ]);
            status.textContent = snapshots.length
                ? `${snapshots.length} five-minute snapshots · data is available only while the option-chain tab was being polled.`
                : 'No saved samples for this period. Keep the option-chain tab open during market hours.';
        } catch (error) {
            status.textContent = error.message;
        }
    }

    async function runOptionChainBacktest() {
        const button = document.getElementById('market-backtest-run');
        const status = document.getElementById('market-backtest-status');
        const underlying = document.getElementById('market-underlying').value;
        const expiry = document.getElementById('market-expiry').value;

        if (!underlying || !expiry) {
            status.textContent = 'Choose an underlying and expiry first.';
            return;
        }

        button.disabled = true;
        status.textContent = 'Evaluating recorded directional reads against later spot samples...';

        try {
            const query = new URLSearchParams({
                underlying,
                expiry,
                days: document.getElementById('market-backtest-days').value,
                horizon_minutes: document.getElementById('market-backtest-horizon').value,
            });
            const response = await fetch(`{{ route('market-intelligence.option-chain.backtest') }}?${query.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            const result = await response.json();

            if (!response.ok) throw new Error(result.message || 'Unable to evaluate saved option-chain signals.');

            document.getElementById('market-backtest-results').hidden = false;
            document.getElementById('market-backtest-signals').textContent = formatOi(result.signals);
            document.getElementById('market-backtest-evaluated').textContent = `${formatOi(result.evaluated)} / ${formatOi(result.skipped)}`;
            document.getElementById('market-backtest-accuracy').textContent = result.accuracy_percent === null
                ? '—'
                : `${Number(result.accuracy_percent).toFixed(1)}%`;
            document.getElementById('market-backtest-average').textContent = result.average_spot_change_percent === null
                ? '—'
                : `${Number(result.average_spot_change_percent) > 0 ? '+' : ''}${Number(result.average_spot_change_percent).toFixed(3)}%`;
            document.getElementById('market-backtest-outcomes').textContent =
                `${formatOi(result.outcomes.up)} / ${formatOi(result.outcomes.down)} / ${formatOi(result.outcomes.flat)}`;
            status.textContent = result.evaluated
                ? `${result.days}-day lookback · ${result.horizon_minutes}-minute horizon · same-direction outcomes only; not a trade simulation.`
                : 'No directional snapshots have enough later data for this evaluation window.';
        } catch (error) {
            status.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    }

    function renderMarketMovers(elementId, records) {
        const body = document.getElementById(elementId);
        body.innerHTML = records.length
            ? records.slice(0, 10).map((record) => {
                const changePercent = record.change_pct;
                const directionClass = Number(changePercent) > 0 ? 'positive' : Number(changePercent) < 0 ? 'negative' : 'muted';
                const changePercentText = changePercent === null ? '—' : `${Number(changePercent).toFixed(2)}%`;

                return `<tr>
                    <td><strong>${escapeHtml(record.symbol)}</strong></td>
                    <td>${escapeHtml(record.ltp === null ? '—' : money(record.ltp))}</td>
                    <td class="${directionClass}">${escapeHtml(changePercentText)}</td>
                    <td>${escapeHtml(formatOi(record.oi))}</td>
                    <td class="${Number(record.change_oi) > 0 ? 'positive' : Number(record.change_oi) < 0 ? 'negative' : 'muted'}">${escapeHtml(formatOiChange(record.change_oi))}</td>
                </tr>`;
            }).join('')
            : '<tr><td class="empty-row" colspan="5">No derivatives data returned.</td></tr>';
    }

    async function loadMarketSummary() {
        const button = document.getElementById('market-summary-refresh');
        const status = document.getElementById('market-summary-status');
        button.disabled = true;
        status.textContent = 'Loading near-expiry derivatives movers and aggregate PCR...';

        try {
            const response = await fetch('{{ route('market-intelligence.summary') }}', {
                headers: { Accept: 'application/json' },
            });
            const data = await response.json();

            if (!response.ok) throw new Error(data.message || 'Unable to load market data.');

            renderMarketMovers('market-gainers-body', data.gainers || []);
            renderMarketMovers('market-losers-body', data.losers || []);
            document.getElementById('market-pcr-body').innerHTML = data.pcr && data.pcr.length
                ? data.pcr.map((ratio) => `<tr><td><strong>${escapeHtml(ratio.underlying)}</strong></td><td>${Number(ratio.pcr).toFixed(3)}</td></tr>`).join('')
                : '<tr><td class="empty-row" colspan="2">No aggregate PCR values returned.</td></tr>';
            status.textContent = `Loaded ${Math.min((data.gainers || []).length, 10)} gainers, ${Math.min((data.losers || []).length, 10)} losers and ${data.pcr?.length || 0} underlying PCR values.`;
        } catch (error) {
            status.textContent = error.message;
            document.getElementById('market-gainers-body').innerHTML = `<tr><td class="empty-row" colspan="5">${escapeHtml(error.message)}</td></tr>`;
            document.getElementById('market-losers-body').innerHTML = `<tr><td class="empty-row" colspan="5">${escapeHtml(error.message)}</td></tr>`;
            document.getElementById('market-pcr-body').innerHTML = `<tr><td class="empty-row" colspan="2">${escapeHtml(error.message)}</td></tr>`;
        } finally {
            button.disabled = false;
        }
    }

    async function loadOptionMetadata() {
        const underlyingSelect = document.getElementById('market-underlying');
        const expirySelect = document.getElementById('market-expiry');
        const status = document.getElementById('market-chain-status');
        const selectedUnderlying = underlyingSelect.value || 'NIFTY';
        expirySelect.disabled = true;
        status.textContent = 'Loading listed underlyings and expiries...';

        try {
            const response = await fetch(`{{ route('market-intelligence.options') }}?underlying=${encodeURIComponent(selectedUnderlying)}`, {
                headers: { Accept: 'application/json' },
            });
            const data = await response.json();

            if (!response.ok) throw new Error(data.message || 'Unable to load option expiries.');

            underlyingSelect.replaceChildren(...data.underlyings.map((underlying) => {
                const option = document.createElement('option');
                option.value = underlying;
                option.textContent = underlying;
                return option;
            }));
            underlyingSelect.value = selectedUnderlying;
            expirySelect.replaceChildren();

            for (const expiry of data.expiries) {
                const option = document.createElement('option');
                option.value = expiry;
                option.textContent = expiry;
                expirySelect.append(option);
            }

            expirySelect.disabled = data.expiries.length === 0;
            status.textContent = data.expiries.length
                ? `Select an expiry and number of strikes, then load the chain.`
                : 'No unexpired contracts are listed for this underlying.';
        } catch (error) {
            status.textContent = error.message;
            expirySelect.replaceChildren(new Option('Expiry unavailable', ''));
        }
    }

    async function loadOptionChain() {
        const button = document.getElementById('market-chain-load');
        const status = document.getElementById('market-chain-status');
        const underlying = document.getElementById('market-underlying').value;
        const expiry = document.getElementById('market-expiry').value;
        const strikeCount = document.getElementById('market-strike-count').value;
        const stats = document.getElementById('market-chain-stats');
        const selection = `${underlying}|${expiry}|${strikeCount}`;

        if (button.disabled) return;

        if (!underlying || !expiry) {
            status.textContent = 'Choose a listed underlying and expiry first.';
            return;
        }

        button.disabled = true;
        const hasExistingChain = !stats.hidden && lastOptionChainSelection === selection;
        status.textContent = hasExistingChain ? 'Refreshing option-chain quotes...' : 'Fetching quotes and previous-close OI. First load may take several seconds.';

        if (!hasExistingChain) {
            stats.hidden = true;
            document.getElementById('market-chain-body').innerHTML = '<tr><td class="empty-row" colspan="19">Loading option-chain quotes and OI history...</td></tr>';
        }

        try {
            const query = new URLSearchParams({ underlying, expiry, strike_count: strikeCount });
            const response = await fetch(`{{ route('market-intelligence.option-chain') }}?${query.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            const data = await response.json();

            if (!response.ok) throw new Error(data.message || 'Unable to load the option chain.');

            stats.hidden = false;
            document.getElementById('market-chain-spot').textContent = money(data.spot);
            const spotChange = data.spot_change;
            const spotChangeElement = document.getElementById('market-chain-spot-change');
            spotChangeElement.textContent = spotChange === null ? '—' : `${Number(spotChange) > 0 ? '+' : ''}${money(spotChange)}`;
            spotChangeElement.className = Number(spotChange) > 0 ? 'positive' : Number(spotChange) < 0 ? 'negative' : '';
            document.getElementById('market-chain-pcr').textContent = data.pcr_visible_strikes === null
                ? '—'
                : Number(data.pcr_visible_strikes).toFixed(3);
            document.getElementById('market-chain-change-pcr').textContent = data.change_oi_pcr === null
                ? '—'
                : Number(data.change_oi_pcr).toFixed(3);
            document.getElementById('market-chain-call-oi').textContent = formatOi(data.calls_oi_visible_strikes);
            document.getElementById('market-chain-put-oi').textContent = formatOi(data.puts_oi_visible_strikes);
            document.getElementById('market-chain-call-change').textContent = formatOiChange(data.calls_change_oi_visible_strikes);
            document.getElementById('market-chain-put-change').textContent = formatOiChange(data.puts_change_oi_visible_strikes);
            const formatOiLevel = (level) => level === null ? '—' : `${formatOi(level.strike)} · ${formatOi(level.oi)} OI`;
            const formatOiMover = (mover) => mover === null ? '—' : `${formatOi(mover.strike)} · ${formatOiChange(mover.change_oi)}`;
            document.getElementById('market-chain-support').textContent = formatOiLevel(data.support_level);
            document.getElementById('market-chain-resistance').textContent = formatOiLevel(data.resistance_level);
            document.getElementById('market-chain-max-pain').textContent =
                data.max_pain_strike === null ? '—' : formatOi(data.max_pain_strike);
            document.getElementById('market-chain-oi-coverage').textContent =
                `${data.oi_quote_coverage.available_contracts}/${data.oi_quote_coverage.total_contracts} contracts`;
            document.getElementById('market-chain-call-addition').textContent = formatOiMover(data.oi_change_movers.calls.addition);
            document.getElementById('market-chain-call-unwinding').textContent = formatOiMover(data.oi_change_movers.calls.unwinding);
            document.getElementById('market-chain-put-addition').textContent = formatOiMover(data.oi_change_movers.puts.addition);
            document.getElementById('market-chain-put-unwinding').textContent = formatOiMover(data.oi_change_movers.puts.unwinding);
            document.getElementById('market-chain-call-change-label').textContent =
                `Call OI change · ${data.oi_change_coverage.calls}/${data.oi_change_coverage.call_contracts} baselines`;
            document.getElementById('market-chain-put-change-label').textContent =
                `Put OI change · ${data.oi_change_coverage.puts}/${data.oi_change_coverage.put_contracts} baselines`;
            document.getElementById('market-chain-read').textContent = data.market_read;
            document.getElementById('market-chain-short-bias').textContent = formatDirection(data.short_term_bias);
            document.getElementById('market-chain-market-state').textContent = formatDirection(data.market_state);
            document.getElementById('market-chain-five-minute-oi').textContent =
                data.five_minute_change_oi.calls === null || data.five_minute_change_oi.puts === null
                    ? '—'
                    : `${formatOiChange(data.five_minute_change_oi.calls)} / ${formatOiChange(data.five_minute_change_oi.puts)}`;
            const impliedVolatility = data.implied_volatility.average_atm_percent;
            const impliedVolatilityChange = data.implied_volatility.change_points;
            document.getElementById('market-chain-iv').textContent = impliedVolatility === null
                ? '—'
                : `${Number(impliedVolatility).toFixed(2)}%${impliedVolatilityChange === null ? '' : ` · ${Number(impliedVolatilityChange) > 0 ? '+' : ''}${Number(impliedVolatilityChange).toFixed(2)} pt`}`;
            const totalVolume = data.volume_analysis.calls === null || data.volume_analysis.puts === null
                ? null
                : data.volume_analysis.calls + data.volume_analysis.puts;
            document.getElementById('market-chain-volume').textContent = totalVolume === null
                ? '—'
                : `${formatOi(totalVolume)}${data.volume_analysis.change === null ? '' : ` · +${formatOi(data.volume_analysis.change)} / 5m`}`;
            document.getElementById('market-chain-breakout').textContent =
                `${formatDirection(data.breakout_confirmation.status)}${data.breakout_confirmation.level === null ? '' : ` · ${formatOi(data.breakout_confirmation.level)}`}`;
            const condition = data.market_condition || {};
            const decision = document.getElementById('market-condition-decision');
            decision.textContent = formatDirection(condition.decision || 'no_trade');
            decision.className = ['strong_bullish', 'bullish'].includes(condition.decision)
                ? 'positive'
                : ['strong_bearish', 'bearish'].includes(condition.decision) ? 'negative' : 'muted';
            document.getElementById('market-condition-summary').textContent = [
                condition.summary,
                ...(condition.reasons || []),
            ].filter(Boolean).join(' ');
            document.getElementById('market-condition-structure').textContent =
                formatDirection(condition.price_structure);
            document.getElementById('market-condition-vwap').textContent =
                condition.vwap === null || condition.vwap === undefined
                    ? 'Unavailable'
                    : `${formatOi(condition.vwap)} · ${formatDirection(condition.vwap_relation)}${condition.vwap_crosses ? ` · ${condition.vwap_crosses} recent crosses` : ''}`;
            document.getElementById('market-condition-rvol').textContent =
                condition.rvol === null || condition.rvol === undefined
                    ? `Unavailable · ${formatOi(condition.rvol_sessions || 0)} comparable sessions`
                    : `${Number(condition.rvol).toFixed(2)}x · ${formatOi(condition.rvol_sessions)} sessions`;
            document.getElementById('market-condition-futures-buildup').textContent =
                condition.futures_buildup
                    ? `${formatDirection(condition.futures_buildup)} · OI Δ ${formatOiChange(condition.futures_oi_change)}`
                    : 'Insufficient OI history';
            document.getElementById('market-condition-underlying-volume').textContent =
                condition.underlying_volume === null || condition.underlying_volume === undefined
                    ? 'Unavailable'
                    : formatOi(condition.underlying_volume);
            const optionIntervalVolume = condition.option_interval_volume || {};
            document.getElementById('market-condition-option-volume').textContent =
                optionIntervalVolume.calls === null || optionIntervalVolume.calls === undefined
                    || optionIntervalVolume.puts === null || optionIntervalVolume.puts === undefined
                    ? '—'
                    : `${formatOi(optionIntervalVolume.calls)} / ${formatOi(optionIntervalVolume.puts)}`;
            const optionVolumeRvol = condition.option_volume_rvol || {};
            document.getElementById('market-condition-option-rvol').textContent =
                optionVolumeRvol.total === null || optionVolumeRvol.total === undefined
                    ? `Unavailable · ${formatOi(optionVolumeRvol.comparable_sessions || 0)} sessions`
                    : `${Number(optionVolumeRvol.total).toFixed(2)}x · ${formatOi(optionVolumeRvol.comparable_sessions)} sessions`;
            const intervalVolumePcr = data.volume_analysis.volume_pcr;
            const intervalVolumePcrChange = data.volume_analysis.volume_pcr_change;
            document.getElementById('market-condition-volume-pcr').textContent =
                intervalVolumePcr === null || intervalVolumePcr === undefined
                    ? '—'
                    : `${Number(intervalVolumePcr).toFixed(3)}${intervalVolumePcrChange === null || intervalVolumePcrChange === undefined ? '' : ` · Δ ${Number(intervalVolumePcrChange) > 0 ? '+' : ''}${Number(intervalVolumePcrChange).toFixed(3)}`}`;
            document.getElementById('market-condition-volume-imbalance').textContent =
                data.volume_analysis.volume_imbalance === null || data.volume_analysis.volume_imbalance === undefined
                    ? '—'
                    : formatOiChange(data.volume_analysis.volume_imbalance);
            const conditionBreakout = condition.breakout_confirmation || {};
            document.getElementById('market-condition-breakout').textContent =
                `${formatDirection(conditionBreakout.status || 'unconfirmed')}${conditionBreakout.level === null || conditionBreakout.level === undefined ? '' : ` · ${formatOi(conditionBreakout.level)}`}${condition.false_breakout ? ' · possible false breakout' : ''}`;
            const supportShift = data.support_resistance_shift.support;
            const resistanceShift = data.support_resistance_shift.resistance;
            const levelShiftText = (value) => value === null
                ? '—'
                : `${Number(value) > 0 ? '+' : ''}${Number(value).toLocaleString('en-IN', { maximumFractionDigits: 2 })}`;
            document.getElementById('market-chain-level-shift').textContent =
                `Support ${levelShiftText(supportShift)} · Resistance ${levelShiftText(resistanceShift)}`;
            const buildupCount = (side) => Object.entries(side)
                .filter(([, count]) => Number(count) > 0)
                .map(([name, count]) => `${formatDirection(name)} ${formatOi(count)}`)
                .join(', ') || 'No classified contracts';
            document.getElementById('market-chain-buildup').textContent =
                `CE: ${buildupCount(data.option_buildup.calls)} · PE: ${buildupCount(data.option_buildup.puts)}`;
            document.getElementById('market-chain-body').innerHTML = data.rows.length
                ? data.rows.map((row) => {
                    const call = row.ce;
                    const put = row.pe;
                    const cell = (option, property) => option && option[property] !== null && option[property] !== undefined
                        ? escapeHtml(property === 'ltp' || property === 'premium_change_five_minute'
                            ? money(option[property])
                            : property === 'iv_percent' ? `${Number(option[property]).toFixed(2)}%`
                                : property === 'change_oi' || property === 'intraday_change_oi' || property === 'five_minute_change_oi' || property === 'volume_change_five_minute'
                                    ? formatOiChange(option[property])
                                    : formatOi(option[property]))
                        : '—';
                    const changeClass = (option, property) => !option || option[property] === null
                        ? 'muted'
                        : Number(option[property]) > 0 ? 'positive' : Number(option[property]) < 0 ? 'negative' : 'muted';
                    const buildupCell = (option) => option?.buildup
                        ? `<span class="buildup-label ${escapeHtml(option.buildup)}">${escapeHtml(formatDirection(option.buildup))}</span>`
                        : '—';

                    return `<tr>
                        <td>${cell(call, 'ltp')}</td>
                        <td>${cell(call, 'oi')}</td>
                        <td class="${changeClass(call, 'change_oi')}">${cell(call, 'change_oi')}</td>
                        <td class="${changeClass(call, 'intraday_change_oi')}">${cell(call, 'intraday_change_oi')}</td>
                        <td class="${changeClass(call, 'five_minute_change_oi')} heat-${Number(call?.five_minute_change_oi) > 0 ? 'positive' : Number(call?.five_minute_change_oi) < 0 ? 'negative' : ''}">${cell(call, 'five_minute_change_oi')}</td>
                        <td class="${changeClass(call, 'premium_change_five_minute')}">${cell(call, 'premium_change_five_minute')}</td>
                        <td class="${changeClass(call, 'volume_change_five_minute')}">${cell(call, 'volume_change_five_minute')}</td>
                        <td>${cell(call, 'iv_percent')}</td>
                        <td>${buildupCell(call)}</td>
                        <td><strong>${escapeHtml(formatOi(row.strike))}</strong></td>
                        <td>${cell(put, 'ltp')}</td>
                        <td>${cell(put, 'oi')}</td>
                        <td class="${changeClass(put, 'change_oi')}">${cell(put, 'change_oi')}</td>
                        <td class="${changeClass(put, 'intraday_change_oi')}">${cell(put, 'intraday_change_oi')}</td>
                        <td class="${changeClass(put, 'five_minute_change_oi')} heat-${Number(put?.five_minute_change_oi) > 0 ? 'positive' : Number(put?.five_minute_change_oi) < 0 ? 'negative' : ''}">${cell(put, 'five_minute_change_oi')}</td>
                        <td class="${changeClass(put, 'premium_change_five_minute')}">${cell(put, 'premium_change_five_minute')}</td>
                        <td class="${changeClass(put, 'volume_change_five_minute')}">${cell(put, 'volume_change_five_minute')}</td>
                        <td>${cell(put, 'iv_percent')}</td>
                        <td>${buildupCell(put)}</td>
                    </tr>`;
                }).join('')
                : '<tr><td class="empty-row" colspan="19">No option contracts were returned.</td></tr>';
            status.textContent = `${data.underlying} · ${data.expiry} · showing ${data.strike_window}/${data.requested_strike_count} strikes · five-minute sample ${tickDateTime.format(new Date(data.sampled_at))}.`;
            lastOptionChainSelection = selection;
            await loadOptionHistory();
            if (document.getElementById('market-chain-auto-refresh').checked && optionChainRefreshTimer === null) {
                optionChainRefreshTimer = window.setInterval(() => {
                    if (!document.hidden && !document.getElementById('option-chain-dashboard').hidden) {
                        loadOptionChain();
                    }
                }, 30000);
            }
        } catch (error) {
            status.textContent = hasExistingChain
                ? `Refresh failed; showing last successful data: ${error.message}`
                : error.message;

            if (!hasExistingChain) {
                document.getElementById('market-chain-body').innerHTML = `<tr><td class="empty-row" colspan="19">${escapeHtml(error.message)}</td></tr>`;
            }
        } finally {
            button.disabled = false;
        }
    }

    function initializeMarketDashboard() {
        if (marketDashboardInitialized) return;

        marketDashboardInitialized = true;
        loadMarketSummary();
    }

    function initializeOptionChainDashboard() {
        if (optionChainDashboardInitialized) return;

        optionChainDashboardInitialized = true;
        loadOptionMetadata();
    }

    document.getElementById('market-summary-refresh').addEventListener('click', loadMarketSummary);
    document.getElementById('market-underlying').addEventListener('change', loadOptionMetadata);
    document.getElementById('market-chain-load').addEventListener('click', loadOptionChain);
    document.getElementById('market-history-load').addEventListener('click', loadOptionHistory);
    document.getElementById('market-history-days').addEventListener('change', loadOptionHistory);
    document.getElementById('market-backtest-run').addEventListener('click', runOptionChainBacktest);
    document.getElementById('market-chain-auto-refresh').addEventListener('change', (event) => {
        if (event.currentTarget.checked && optionChainRefreshTimer === null) {
            loadOptionChain();
        } else if (!event.currentTarget.checked && optionChainRefreshTimer !== null) {
            clearInterval(optionChainRefreshTimer);
            optionChainRefreshTimer = null;
        }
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
