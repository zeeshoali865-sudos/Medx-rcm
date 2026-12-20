document.addEventListener('DOMContentLoaded', function () {

    const configElement =
        document.getElementById('chargeConfig');

    if (!configElement) return;

    const config = JSON.parse(configElement.textContent);

    const form = document.getElementById('chargeForm');

    const diagnosisContainer =
        document.getElementById('diagnosisContainer');

    const procedureContainer =
        document.getElementById('procedureContainer');

    const patientId = document.getElementById('patientId');
    const providerId = document.getElementById('providerId');
    const insuranceId = document.getElementById('insuranceId');
    const serviceDate = document.getElementById('serviceDate');
    const billingType = document.getElementById('billingType');

    let fees = {};
    let insuranceRecords = [];
    let requestNumber = 0;
    let lineCounter = 0;

    const currency = new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD'
    });

    function escapeHtml(value) {

        return String(value ?? '').replace(
            /[&<>"']/g,
            char => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            })[char]
        );
    }

    function options(records, selected, useCode = false) {

        return records.map(record => {

            const value = useCode
                ? record.code
                : record.id;

            return `
                <option value="${escapeHtml(value)}"
                    ${String(value) === String(selected)
                        ? 'selected' : ''}>

                    ${escapeHtml(record.code)}
                    -
                    ${escapeHtml(record.description)}

                </option>
            `;

        }).join('');
    }

    function refreshIcons() {

        if (window.lucide) {
            window.lucide.createIcons();
        }
    }

    function refreshDiagnosisLabels() {

        const rows = diagnosisContainer.querySelectorAll(
            '.diagnosis-row'
        );

        rows.forEach((row, index) => {

            row.querySelector('.diagnosis-position')
                .textContent =
                    String.fromCharCode(65 + index);

        });

        document.getElementById('addDiagnosis').disabled =
            rows.length >= 12;

        refreshPointers();
    }

    function addDiagnosis(selected = '') {

        if (
            diagnosisContainer.children.length >= 12
        ) return;

        const row = document.createElement('div');

        row.className = 'diagnosis-row';

        row.innerHTML = `
            <span class="diagnosis-position"></span>

            <select name="diagnoses[]" required>

                <option value="">
                    Select ICD-10-CM Diagnosis
                </option>

                ${options(
                    config.codes.diagnoses,
                    selected
                )}

            </select>

            <button type="button"
                    class="charge-remove"
                    title="Remove diagnosis">

                <i data-lucide="trash-2"></i>

            </button>
        `;

        row.querySelector('select')
            .addEventListener('change', refreshPointers);

        row.querySelector('button')
            .addEventListener('click', function () {

                if (
                    diagnosisContainer.children.length <= 1
                ) return;

                // Clear pointers to prevent shifted references.

                procedureContainer
                    .querySelectorAll('.pointer-list input')
                    .forEach(input => input.checked = false);

                row.remove();

                refreshDiagnosisLabels();
            });

        diagnosisContainer.appendChild(row);

        refreshDiagnosisLabels();
        refreshIcons();
    }

    function refreshPointers() {

        const diagnosisRows = Array.from(
            diagnosisContainer.querySelectorAll('select')
        );

        procedureContainer
            .querySelectorAll('.procedure-row')
            .forEach(row => {

                const pointerList =
                    row.querySelector('.pointer-list');

                const existing = Array.from(
                    pointerList.querySelectorAll(
                        'input:checked'
                    )
                ).map(input => Number(input.value));

                const selected = pointerList.dataset.initial
                    ? JSON.parse(pointerList.dataset.initial)
                    : existing;

                delete pointerList.dataset.initial;

                pointerList.innerHTML =
                    diagnosisRows.map((select, index) => {

                        const position = index + 1;

                        const label = String.fromCharCode(
                            65 + index
                        );

                        return `
                            <label class="pointer-option">

                                <input type="checkbox"
                                    name="lines[${row.dataset.key}][pointers][]"
                                    value="${position}"
                                    ${selected.map(Number)
                                        .includes(position)
                                        ? 'checked' : ''}>

                                ${label}

                            </label>
                        `;

                    }).join('');

                pointerList.querySelectorAll('input')
                    .forEach(input => {

                        input.addEventListener(
                            'change',
                            function () {

                                if (
                                    pointerList.querySelectorAll(
                                        'input:checked'
                                    ).length > 4
                                ) {

                                    input.checked = false;

                                    alert(
                                        'Maximum four diagnosis pointers.'
                                    );
                                }
                            }
                        );
                    });
            });
    }

    function addProcedure(data = {}) {

        if (
            procedureContainer.children.length >= 20
        ) return;

        const key = lineCounter++;

        const row = document.createElement('div');

        row.className = 'procedure-row';
        row.dataset.key = key;

        let modifierFields = '';

        for (let i = 1; i <= 4; i++) {

            modifierFields += `
                <div class="module-field">

                    <label>Modifier ${i}</label>

                    <select name="lines[${key}][modifier_${i}]"
                            class="modifier-select">

                        <option value="">None</option>

                        ${options(
                            config.codes.modifiers,
                            data['modifier_' + i],
                            true
                        )}

                    </select>

                </div>
            `;
        }

        row.innerHTML = `

            <div class="procedure-heading">

                <strong class="procedure-title">
                    Service Line
                </strong>

                <button type="button"
                        class="charge-remove">

                    <i data-lucide="trash-2"></i>

                </button>

            </div>

            <div class="procedure-grid">

                <div class="module-field procedure-code-field">

                    <label>Procedure Code *</label>

                    <select
                        name="lines[${key}][procedure_code_id]"
                        class="procedure-code"
                        required>

                        <option value="">
                            Select CPT / HCPCS
                        </option>

                        ${options(
                            config.codes.procedures,
                            data.procedure_code_id
                        )}

                    </select>

                </div>

                <div class="module-field">

                    <label>Units *</label>

                    <input
                        type="number"
                        name="lines[${key}][units]"
                        class="charge-units"
                        min="0.01"
                        max="999.99"
                        step="0.01"
                        value="${escapeHtml(data.units ?? '1')}"
                        required>

                </div>

                <div class="module-field">

                    <label>Unit Charge ($)</label>

                    <input
                        type="number"
                        name="lines[${key}][unit_charge]"
                        class="charge-rate"
                        min="0"
                        max="999999.99"
                        step="0.01"
                        value="${escapeHtml(data.unit_charge ?? '0.00')}"
                        required>

                </div>

                <div class="module-field">

                    <label>Line Total</label>

                    <div class="line-total">$0.00</div>

                </div>

            </div>

            <div class="modifier-grid">

                ${modifierFields}

            </div>

            <div class="pointer-section">

                <span>Diagnosis Pointers *</span>

                <div class="pointer-list"></div>

            </div>
        `;

        row.querySelector('.pointer-list')
            .dataset.initial = JSON.stringify(
                Array.isArray(data.pointers)
                    ? data.pointers
                    : [1]
            );

        row.querySelector('.procedure-code')
            .addEventListener('change', function () {

                const rate = fees[this.value];

                row.querySelector('.charge-rate').value =
                    rate !== undefined
                        ? Number(rate).toFixed(2)
                        : '0.00';

                calculateTotals();
            });

        row.querySelector('.charge-remove')
            .addEventListener('click', function () {

                if (
                    procedureContainer.children.length <= 1
                ) return;

                row.remove();

                updateLineNumbers();
                calculateTotals();
            });

        row.addEventListener('input', calculateTotals);
        row.addEventListener('change', calculateTotals);

        procedureContainer.appendChild(row);

        refreshPointers();
        updateLineNumbers();
        calculateTotals();
        refreshIcons();
    }

    function updateLineNumbers() {

        procedureContainer
            .querySelectorAll('.procedure-row')
            .forEach((row, index) => {

                row.querySelector('.procedure-title')
                    .textContent = 'Service Line ' + (index + 1);
            });

        document.getElementById('addProcedure').disabled =
            procedureContainer.children.length >= 20;
    }

    function decimalCents(value) {

        const text = String(value);

        if (!/^\d+(\.\d{1,2})?$/.test(text)) {
            return 0;
        }

        const parts = text.split('.');

        return Number(parts[0]) * 100
            + Number((parts[1] || '').padEnd(2, '0'));
    }

    function calculateTotals() {

        let totalCents = 0;
        let duplicate = false;

        const seen = new Set();

        const rows = procedureContainer.querySelectorAll(
            '.procedure-row'
        );

        rows.forEach(row => {

            const units = decimalCents(
                row.querySelector('.charge-units').value
            );

            const rate = decimalCents(
                row.querySelector('.charge-rate').value
            );

            const lineCents = Math.floor(
                (units * rate + 50) / 100
            );

            totalCents += lineCents;

            row.querySelector('.line-total').textContent =
                currency.format(lineCents / 100);

            const code = row.querySelector(
                '.procedure-code'
            ).value;

            const modifiers = Array.from(
                row.querySelectorAll('.modifier-select')
            ).map(select => select.value)
                .filter(Boolean)
                .sort();

            const signature =
                code + ':' + modifiers.join(',');

            if (code && seen.has(signature)) {
                duplicate = true;
            }

            if (code) seen.add(signature);
        });

        document.getElementById('grandTotal')
            .textContent = currency.format(totalCents / 100);

        document.getElementById('lineCount')
            .textContent = rows.length + ' service lines · USD';

        document.getElementById('duplicateWarning')
            .hidden = !duplicate;
    }

    function updateBillingType() {

        const selfPay = billingType.value === 'self_pay';

        insuranceId.disabled = selfPay;
        insuranceId.required = !selfPay;

        if (selfPay) {
            insuranceId.value = '';
        }

        updateEligibility();
    }

    function updateEligibility() {

        const message = document.getElementById(
            'eligibilityMessage'
        );

        if (billingType.value === 'self_pay') {

            message.textContent = 'Self-pay encounter.';
            return;
        }

        const insurance = insuranceRecords.find(
            item => String(item.id) === insuranceId.value
        );

        message.textContent = insurance
            ? 'Last local eligibility: ' +
                insurance.eligibility_status.replaceAll('_', ' ') +
                '. Service date will be checked on save.'
            : '';
    }

    async function loadPatient(
        selectedProvider = '',
        selectedInsurance = ''
    ) {

        const request = ++requestNumber;

        const message = document.getElementById(
            'lookupMessage'
        );

        providerId.innerHTML =
            '<option value="">Select Provider</option>';

        insuranceId.innerHTML =
            '<option value="">Select Insurance</option>';

        document.getElementById('practiceName').value = '';

        fees = {};
        insuranceRecords = [];

        if (!patientId.value) {

            message.textContent = '';
            updateBillingType();
            return;
        }

        message.textContent = 'Loading billing information...';

        try {

            const params = new URLSearchParams({
                patient_id: patientId.value,
                service_date: serviceDate.value
            });

            const response = await fetch(
                'lookup.php?' + params.toString(),
                {cache: 'no-store'}
            );

            const data = await response.json();

            if (request !== requestNumber) return;

            if (!response.ok || data.error) {

                throw new Error(
                    data.error || 'Lookup failed.'
                );
            }

            document.getElementById('practiceName')
                .value = data.practice_name;

            data.providers.forEach(provider => {

                const label =
                    provider.first_name + ' ' +
                    provider.last_name + ' ' +
                    (provider.credentials || '');

                providerId.add(
                    new Option(label, provider.id)
                );
            });

            insuranceRecords = data.insurances;

            data.insurances.forEach(insurance => {

                const label =
                    insurance.payer_name + ' — ' +
                    insurance.insurance_priority + ' — ' +
                    insurance.member_id;

                insuranceId.add(
                    new Option(label, insurance.id)
                );
            });

            providerId.value = String(selectedProvider || '');

            insuranceId.value = String(selectedInsurance || '');

            fees = data.fees || {};

            message.textContent =
                'Billing information loaded. ' +
                'Reselect a procedure to apply its current standard fee.';

            updateBillingType();

        } catch (error) {

            if (request !== requestNumber) return;

            message.textContent = error.message;
        }
    }

    document.getElementById('addDiagnosis')
        .addEventListener('click', () => addDiagnosis());

    document.getElementById('addProcedure')
        .addEventListener('click', () => addProcedure());

    patientId.addEventListener('change', () => loadPatient());

    serviceDate.addEventListener('change', () => {

        loadPatient(
            providerId.value,
            insuranceId.value
        );
    });

    insuranceId.addEventListener('change', updateEligibility);

    billingType.addEventListener('change', updateBillingType);

    form.addEventListener('submit', function (event) {

        const rows = procedureContainer.querySelectorAll(
            '.procedure-row'
        );

        for (const row of rows) {

            const count = row.querySelectorAll(
                '.pointer-list input:checked'
            ).length;

            if (count < 1 || count > 4) {

                event.preventDefault();

                alert(
                    'Select one to four diagnosis pointers for every procedure.'
                );

                return;
            }
        }
    });

    if (config.diagnoses.length) {

        config.diagnoses.forEach(addDiagnosis);

    } else {

        addDiagnosis();
    }

    if (config.lines.length) {

        config.lines.forEach(addProcedure);

    } else {

        addProcedure();
    }

    loadPatient(
        config.provider_id,
        config.insurance_id
    );

    calculateTotals();
    refreshIcons();

});