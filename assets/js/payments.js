document.addEventListener('DOMContentLoaded', () => {

    const search = document.getElementById('paymentSearch');

    if (search) {

        search.addEventListener('input', () => {

            const query = search.value.toLowerCase();

            document.querySelectorAll(
                '#paymentTable tbody tr'
            ).forEach(row => {

                row.style.display = row.textContent
                    .toLowerCase()
                    .includes(query)
                    ? ''
                    : 'none';

            });
        });
    }

    const form = document.getElementById('paymentForm');

    if (!form) return;

    const claimSelect = document.getElementById('paymentClaim');
    const sourceSelect = document.getElementById('paymentSource');
    const linesBody = document.getElementById('paymentLines');
    const summary = document.getElementById('paymentClaimSummary');
    const postButton = document.getElementById('postPaymentButton');

    let claimBalance = 0;
    let requestId = 0;
    let loaded = false;

    const cents = value => Math.round(Number(value || 0) * 100);

    const money = value => new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD'
    }).format(value / 100);

    function createCell(row, text) {

        const cell = document.createElement('td');

        cell.textContent = text;

        row.appendChild(cell);

        return cell;
    }

    function createInput(row, lineId, field, optional = false) {

        const cell = document.createElement('td');
        const input = document.createElement('input');

        input.type = 'number';
        input.min = '0';
        input.max = '9999999999.99';
        input.step = '0.01';

        input.name = `lines[${lineId}][${field}]`;

        input.dataset.field = field;

        input.value = optional ? '' : '0.00';

        input.placeholder = optional ? 'Optional' : '0.00';

        input.addEventListener('input', calculate);

        cell.appendChild(input);
        row.appendChild(cell);
    }

    function calculate() {

        let paid = 0;
        let adjustment = 0;
        let responsibility = 0;
        let valid = loaded;

        const patientMode = sourceSelect.value === 'patient';

        linesBody.querySelectorAll('tr').forEach(row => {

            const read = field => {

                const input = row.querySelector(
                    `[data-field="${field}"]`
                );

                if (!input || input.disabled) return 0;

                if (!input.checkValidity()) valid = false;

                return cents(input.value);
            };

            const linePaid = read('paid');
            const lineAdjustment = read('adjustment');

            const lineResponsibility =
                read('copay') +
                read('deductible') +
                read('coinsurance');

            const remaining = Number(row.dataset.remaining);
            const patientBalance = Number(row.dataset.patientBalance);

            if (patientMode) {

                if (linePaid > patientBalance) valid = false;

            } else {

                if (
                    linePaid +
                    lineAdjustment +
                    lineResponsibility >
                    remaining - patientBalance
                ) {
                    valid = false;
                }
            }

            paid += linePaid;
            adjustment += lineAdjustment;
            responsibility += lineResponsibility;
        });

        const remaining = claimBalance - paid - adjustment;

        document.getElementById('totalPayment').textContent =
            money(paid);

        document.getElementById('totalAdjustment').textContent =
            money(adjustment);

        document.getElementById('totalResponsibility').textContent =
            money(responsibility);

        document.getElementById('remainingBalance').textContent =
            money(remaining);

        postButton.disabled =
            !valid ||
            remaining < 0 ||
            paid + adjustment + responsibility <= 0;
    }

    function updateSource() {

        const patientMode = sourceSelect.value === 'patient';

        linesBody.querySelectorAll('input').forEach(input => {

            if (input.dataset.field !== 'paid') {

                input.disabled = patientMode;

                if (patientMode) {

                    input.value = [
                        'allowed',
                        'expected'
                    ].includes(input.dataset.field)
                        ? ''
                        : '0.00';
                }
            }
        });

        calculate();
    }

    async function loadClaim() {

        const currentRequest = ++requestId;

        loaded = false;

        linesBody.replaceChildren();

        claimBalance = 0;

        postButton.disabled = true;

        calculate();

        if (!claimSelect.value) {

            summary.textContent =
                'Select a claim to load its service lines.';

            return;
        }

        summary.textContent = 'Loading claim details...';

        try {

            const response = await fetch(
                'lookup.php?claim_id=' +
                encodeURIComponent(claimSelect.value),
                {
                    credentials: 'same-origin',
                    cache: 'no-store'
                }
            );

            const data = await response.json();

            if (currentRequest !== requestId) return;

            if (!response.ok || !data.success) {
                throw new Error('Claim unavailable.');
            }

            claimBalance = cents(data.balance);

            summary.textContent =
                `${data.claim_number} | ${data.patient_name} | ` +
                `Outstanding: ${money(claimBalance)}`;

            data.lines.forEach(line => {

                const row = document.createElement('tr');

                row.dataset.remaining = cents(line.remaining);

                row.dataset.patientBalance =
                    cents(line.patient_balance);

                const codeCell = createCell(row, line.code);

                codeCell.title = line.description;

                createCell(row, money(cents(line.remaining)));

                createCell(row, money(cents(line.patient_balance)));

                createInput(row, line.id, 'allowed', true);

                createInput(row, line.id, 'paid');

                createInput(row, line.id, 'adjustment');

                createInput(row, line.id, 'copay');

                createInput(row, line.id, 'deductible');

                createInput(row, line.id, 'coinsurance');

                createInput(row, line.id, 'expected', true);

                linesBody.appendChild(row);
            });

            loaded = true;

            updateSource();

        } catch (error) {

            if (currentRequest !== requestId) return;

            summary.textContent =
                'Unable to load claim. Please try again.';

            loaded = false;

            postButton.disabled = true;
        }
    }

    claimSelect.addEventListener('change', loadClaim);

    sourceSelect.addEventListener('change', updateSource);

    form.addEventListener('submit', event => {

        calculate();

        if (postButton.disabled) {

            event.preventDefault();

            return;
        }

        const confirmed = window.confirm(
            'Confirm this payment and update claim balances?'
        );

        if (!confirmed) {

            event.preventDefault();

            return;
        }

        postButton.disabled = true;

        postButton.textContent = 'Posting Payment...';
    });

    if (claimSelect.value) {

        loadClaim();
    }
});