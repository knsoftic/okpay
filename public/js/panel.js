/* OKPAY panel. Every part looks for its own elements and does nothing without them. */
(() => {
    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
    const money = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    // ---- Times in the reader's own time zone -------------------------------
    const clock = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
    $$('time[data-local]').forEach((el) => {
        const date = new Date(el.dateTime);
        if (!Number.isNaN(date.getTime())) {
            el.textContent = clock.format(date);
            el.title = date.toLocaleString();
        }
    });

    // ---- Small helpers: copy, show/hide, filters that submit themselves ----
    $$('[data-copy]').forEach((button) => button.addEventListener('click', async () => {
        const input = document.getElementById(button.dataset.copy);
        try {
            await navigator.clipboard.writeText(input.value);
        } catch (e) { // no clipboard access without https
            const type = input.type;
            input.type = 'text';
            input.select();
            document.execCommand('copy');
            input.type = type;
        }
        const text = $('span', button);
        const label = button.dataset.label ??= text.textContent;
        text.textContent = 'Copied';
        setTimeout(() => { text.textContent = label; }, 1500);
    }));

    $$('[data-toggle]').forEach((button) => button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.toggle);
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.textContent = show ? 'Hide' : 'Show';
    }));

    $$('[data-submit]').forEach((select) => select.addEventListener('change', () => select.form.requestSubmit()));

    // A form is sent once: the button stays off until the next page (or "back") is there.
    $$('form').forEach((form) => form.addEventListener('submit', (event) => {
        if (event.defaultPrevented || form.method === 'get') return;
        const button = $('button[type=submit], button:not([type])', form);
        if (!button) return;
        setTimeout(() => {
            button.disabled = true;
            if (button.dataset.busy) button.textContent = button.dataset.busy;
        });
    }));
    window.addEventListener('pageshow', (event) => { if (event.persisted) location.reload(); });

    // ---- PIN pad -------------------------------------------------------------
    const pad = $('[data-pinpad]');
    if (pad) {
        const input = $('input[name=pin]', pad);
        const slots = $$('.slots i', pad);
        let sent = false;
        const show = () => {
            input.value = input.value.replace(/\D/g, '').slice(0, 4);
            slots.forEach((slot, i) => {
                slot.classList.toggle('full', i < input.value.length);
                slot.classList.toggle('next', i === input.value.length);
            });
            if (input.value.length === 4 && !sent) {
                sent = true;
                setTimeout(() => pad.requestSubmit(), 120);
            }
        };
        input.addEventListener('input', show);
        $$('[data-key]', pad).forEach((key) => key.addEventListener('click', () => {
            input.value = key.dataset.key === 'erase' ? input.value.slice(0, -1) : input.value + key.dataset.key;
            show();
        }));
        show();
    }

    // ---- Live balances ---------------------------------------------------------
    const askBalance = async (url) => {
        const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (res.status === 401 || res.status === 419) return { loggedOut: true };
        return res.json();
    };

    // One look per account on the accounts page.
    $$('[data-mini-balance]').forEach(async (el) => {
        try {
            const data = await askBalance(el.dataset.miniBalance);
            el.textContent = data.ok ? `${money.format(Number(data.balance))} ${el.dataset.currency}` : 'Not available';
            if (!data.ok) {
                el.classList.add('bad');
                el.title = data.message || '';
            }
        } catch (e) {
            el.textContent = 'Not available';
            el.classList.add('bad');
        }
    });

    const box = $('[data-balances]');
    if (box) liveBalances(box);

    function liveBalances(root) {
        const POLL_MS = 15000;
        const remember = (key, value) => { try { localStorage.setItem(key, value); } catch (e) { /* private mode */ } };
        const recall = (key) => { try { return localStorage.getItem(key); } catch (e) { return null; } };
        const ago = (date) => {
            const s = Math.max(0, Math.round((Date.now() - date) / 1000));
            return s < 5 ? 'just now' : s < 60 ? `${s}s ago` : `${Math.floor(s / 60)}m ago`;
        };
        let timer = null;

        const cards = $$('[data-balance]', root).map((el) => {
            const role = (name) => $(`[data-role=${name}]`, el);
            const card = {
                el, select: role('currency'), amount: role('amount'), cur: role('cur'), delta: role('delta'), error: role('error'),
                state: role('state'), updated: role('updated'), button: role('refresh'), last: {}, checkedAt: null, busy: false,
            };
            const key = `balance-currency:${el.dataset.memory}`;
            const saved = recall(key);
            if (saved && [...card.select.options].some((o) => o.value === saved)) card.select.value = saved;
            card.select.addEventListener('change', () => { remember(key, card.select.value); load(card); });
            card.button.addEventListener('click', () => load(card, true));
            return card;
        });

        const setState = (card, state, label) => {
            card.el.classList.remove('ok', 'error', 'loading');
            card.el.classList.add(state);
            card.state.textContent = label;
        };
        const link = (href, text) => Object.assign(document.createElement('a'), { href, textContent: text });

        async function load(card, fresh = false) {
            if (card.busy) return;
            card.busy = true;
            const currency = card.select.value;
            card.cur.textContent = currency;
            card.button.classList.add('busy');
            if (card.last[currency] === undefined) {
                card.amount.textContent = '—';
                setState(card, 'loading', 'Loading');
            } else {
                card.amount.textContent = money.format(card.last[currency]);
            }

            try {
                const params = new URLSearchParams({ gateway: card.el.dataset.gateway, currency });
                if (fresh) params.set('fresh', '1');
                const data = await askBalance(`${card.el.dataset.url}?${params}`);

                if (data.loggedOut) {
                    card.error.replaceChildren('Your login has expired. ', link(root.dataset.login, 'Log in again'));
                    setState(card, 'error', 'Logged out');
                    stop();
                    return;
                }
                if (card.select.value !== currency) return; // changed meanwhile

                if (data.ok) {
                    const value = Number(data.balance);
                    const before = card.last[currency];
                    card.amount.textContent = money.format(value);
                    card.error.textContent = '';
                    setState(card, 'ok', 'Live');
                    if (before !== undefined && Math.abs(value - before) >= 0.005) flash(card, value - before);
                    card.last[currency] = value;
                } else {
                    card.error.textContent = data.message || 'Could not read the balance.';
                    if (/not configured/i.test(data.message || '') && card.el.dataset.settings) {
                        card.error.append(' ', link(card.el.dataset.settings, 'Open Settings'));
                    }
                    setState(card, 'error', 'Error');
                }
                card.checkedAt = data.checked_at ? new Date(data.checked_at) : new Date();
            } catch (e) {
                card.error.textContent = 'No connection to the server. Trying again…';
                setState(card, 'error', 'Offline');
            } finally {
                card.busy = false;
                card.button.classList.remove('busy');
                tick();
                if (card.select.value !== currency) load(card); // switched while this answer was on its way
            }
        }

        function flash(card, change) {
            card.delta.textContent = (change > 0 ? '+' : '−') + money.format(Math.abs(change));
            card.delta.className = `delta show ${change > 0 ? 'up' : 'down'}`;
            setTimeout(() => card.delta.classList.remove('show'), 6000);
        }

        const tick = () => cards.forEach((card) => { card.updated.textContent = card.checkedAt ? ago(card.checkedAt) : ''; });
        const pollAll = () => cards.forEach((card) => load(card));
        const start = () => { if (!timer) { pollAll(); timer = setInterval(pollAll, POLL_MS); } };
        const stop = () => { clearInterval(timer); timer = null; };

        // Don't ask the gateways while the tab is in the background; catch up when it's back.
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                stop();
                cards.forEach((card) => { if (card.el.classList.contains('ok')) card.state.textContent = 'Paused'; });
            } else {
                start();
            }
        });
        setInterval(tick, 1000);
        start();
    }

    // ---- Pay in / pay out form -----------------------------------------------------
    const form = $('[data-pay]');
    const configEl = $('#pay-config');
    if (form && configEl) payForm(form, JSON.parse(configEl.textContent));

    function payForm(form, { channels, labels: gatewayLabels, bankCodes, methods, old }) {
        const type = form.dataset.pay;
        const radios = $$('input[name=gateway]', form);
        const currency = $('[data-role=currency]', form);
        const payType = $('[data-role=pay_type]', form);
        const extra = $('[data-role=extra]', form);
        const gateway = () => (radios.find((r) => r.type !== 'radio' || r.checked) || radios[0]).value;
        const list = () => channels[gateway()] || {};

        // The gateways' field names in plain words, where they mean something special.
        const base = {
            account: 'Account or wallet number', userName: 'Name of the receiver', bankCode: 'Bank code', phone: 'Phone',
            email: 'Email', realname: 'Username', reserve1: 'reserve1', reserve2: 'reserve2', reserve3: 'reserve3',
        };
        const special = {
            okpay: {
                payin: {
                    TRY: { reserve1: 'Bank code', reserve2: 'First name', reserve3: 'Last name' },
                    KRW: { reserve1: 'First name', reserve2: 'Last name' },
                },
                payout: {
                    INR: { reserve1: 'IFSC code' },
                    PHP: { reserve1: 'Bank code' },
                    TRY: { account: 'IBAN', reserve1: 'First name', reserve2: 'Last name' },
                    KRW: { reserve1: 'First name', reserve2: 'Last name' },
                },
            },
            haoxpay: {
                payin: {},
                payout: {
                    INR: { account: 'UPI ID or bank account', bankCode: 'IFSC code', userName: 'Name of the receiver (English letters)' },
                    BDT: { account: 'Wallet phone number' },
                    PKR: { account: 'Wallet phone or bank account', bankCode: 'Bank' },
                    PHP: { account: 'Wallet phone (09…) or bank account', bankCode: 'Bank code (BNORP, GRABPAY…)' },
                    IDR: { account: 'Bank account or wallet phone', bankCode: 'Bank or wallet code (BCA, OVO…)' },
                    VND: { account: 'Bank account', bankCode: 'Bank code (VIETCOMBANK…)' },
                },
            },
        };

        const fill = (select, values, selected, text = (v) => v) => {
            select.replaceChildren(...values.map((v) => new Option(text(v), v, false, v === selected)));
        };

        const typed = {}; // keep what was typed when the method changes
        const renderFields = () => {
            const names = (list()[currency.value] || {})[payType.value] || [];
            const named = ((special[gateway()] || {})[type] || {})[currency.value] || {};
            extra.replaceChildren(...names.map((name) => {
                const wrap = Object.assign(document.createElement('div'), { className: 'field' });
                const label = Object.assign(document.createElement('label'), { htmlFor: `f-${name}`, textContent: named[name] || base[name] || name });
                // A known bank list turns the bank code box into a dropdown.
                const banks = name === 'bankCode' && type === 'payout' ? (bankCodes[gateway()] || {})[currency.value] : null;
                const input = document.createElement(banks ? 'select' : 'input');
                if (banks) {
                    input.add(new Option('Choose the bank', ''));
                    Object.entries(banks).forEach(([code, bank]) => input.add(new Option(bank, code)));
                }
                Object.assign(input, { id: `f-${name}`, name, required: true, autocomplete: 'off' });
                if (name === 'email') input.type = 'email';
                input.value = typed[name] ?? old[name] ?? '';
                if (banks && input.selectedIndex < 0) input.value = ''; // old value not in the list
                input.addEventListener('input', () => { typed[name] = input.value; });
                wrap.append(label, input);
                return wrap;
            }));
        };
        const renderPayTypes = () => {
            fill(payType, Object.keys(list()[currency.value] || {}), old.pay_type, (code) => methods[code] || code);
            renderFields();
        };
        const renderCurrencies = () => {
            Object.keys(channels).forEach((name) => form.classList.toggle(`gw-${name}`, name === gateway()));
            const currencies = Object.keys(list());
            const wanted = currency.value || old.currency || 'PKR';
            fill(currency, currencies, currencies.includes(wanted) ? wanted : currencies[0]);
            renderPayTypes();
        };

        renderCurrencies();
        radios.forEach((r) => r.addEventListener('change', renderCurrencies));
        currency.addEventListener('change', renderPayTypes);
        payType.addEventListener('change', renderFields);

        // Payouts: show once more what is about to be sent.
        const dialog = $('[data-role=confirm]');
        if (!dialog || !dialog.showModal) return;
        let confirmed = false;
        form.addEventListener('submit', (event) => {
            if (confirmed) return;
            event.preventDefault();
            const shown = (el) => (el.tagName === 'SELECT' ? el.selectedOptions[0]?.textContent : el.value);
            const amount = Number(form.elements.money.value);
            const rows = [
                ['Amount', `${Number.isFinite(amount) ? money.format(amount) : form.elements.money.value} ${currency.value}`],
                ['Through', gatewayLabels[gateway()]],
                ['Send to', shown(payType)],
                ...$$('.field', extra).map((field) => [$('label', field).textContent, shown($('input, select', field))]),
            ];
            $('[data-role=summary]', dialog).replaceChildren(...rows.map(([name, value]) => {
                const row = document.createElement('div');
                row.append(Object.assign(document.createElement('dt'), { textContent: name }), Object.assign(document.createElement('dd'), { textContent: value }));
                return row;
            }));
            dialog.showModal();
        }, { capture: true });
        $('[data-role=cancel]', dialog).addEventListener('click', () => dialog.close());
        $('[data-role=send]', dialog).addEventListener('click', (event) => {
            confirmed = true;
            event.currentTarget.disabled = true;
            event.currentTarget.textContent = 'Sending…';
            form.requestSubmit();
        });
    }
})();
