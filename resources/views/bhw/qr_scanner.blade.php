@extends('templates.layout')

@section('CSSown')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    .qr-muted { color: #64748b; font-size: 14px; line-height: 1.5; }
    .qr-btn { border: 0; border-radius: 9px; padding: 11px 16px; font-weight: 600; cursor: pointer; }
    .qr-btn-primary { background: #155eef; color: white; }
    .qr-btn-secondary { background: #eef2f7; color: #263449; }
    .qr-btn:disabled { opacity: .55; cursor: not-allowed; }
    .qr-status { margin-top: 14px; padding: 12px 14px; border-radius: 9px; background: #f1f5f9; color: #334155; font-size: 14px; }
    .qr-status.error { background: #fef2f2; color: #b91c1c; }
    .qr-status.success { background: #ecfdf5; color: #047857; }
    .qr-results[hidden] { display: none; }
    .qr-detail-group { border:1px solid #e2e8f0; border-radius:12px; padding:16px; margin:16px 0; }
    .qr-detail-group h4 { margin:0 0 14px; color:#173b82; font-size:14px; text-transform:uppercase; letter-spacing:.04em; }
    .qr-diagnosis-form { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; }
    .qr-diagnosis-form label { display:block; font-size:13px; font-weight:500; margin-bottom:6px; }
    .qr-diagnosis-form input,.qr-diagnosis-form textarea { width:100%; box-sizing:border-box; border:1px solid #cbd5e1; border-radius:9px; padding:10px 11px; font:inherit; }
    .qr-diagnosis-form .full { grid-column:1/-1; }
    .qr-diagnosis-form textarea { min-height:80px; resize:vertical; }
    .qr-section { scroll-margin-top:24px; }
    .qr-section { margin-top: 22px; }
    .qr-section h3 { margin: 0 0 10px; font-size: 16px; font-weight: 600; }
    .qr-health-records-heading { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 10px; }
    .qr-health-records-heading h3 { margin: 0; }
    .qr-table-wrap { overflow-x: auto; }
    .qr-table { border-collapse: collapse; width: 100%; font-size: 13px; }
    .qr-table th, .qr-table td { text-align: left; padding: 10px 9px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
    .qr-table th { color: #475569; background: #f8fafc; font-weight: 700; white-space: nowrap; }
    .qr-no-records { color: #64748b; padding: 12px 0; font-size: 14px; }
    @media (max-width: 600px) { .qr-diagnosis-form { grid-template-columns:1fr; } .qr-diagnosis-form .full { grid-column:auto; } }
</style>
<link rel="stylesheet" href="{{ asset('css/bhw/shared-ui.css') }}">
<link rel="stylesheet" href="{{ asset('css/bhw/qr-checker-alignment.css') }}?v={{ filemtime(public_path('css/bhw/qr-checker-alignment.css')) }}">
@endsection

@section('content')
<div class="qr-page">
    <header id="qr-scan-heading" class="qr-heading">
        <h1>Citizen QR Checker</h1>
        <p>Scan a citizen's Health ID to verify the record and review authorized health information.</p>
    </header>

    <div class="qr-layout">
        <button id="qr-scan-another" class="qr-back-link" type="button" hidden><i class="bx bx-left-arrow-alt" aria-hidden="true"></i> Scan another Health ID</button>
        <section id="qr-scan-panel" class="qr-panel" aria-labelledby="scanner-title">
            <div class="qr-panel-heading">
                <h2 id="scanner-title">Scan Health ID</h2>
                <span id="qr-camera-status" class="qr-camera-status" role="status" data-state="stopped">Camera stopped</span>
            </div>
            <div id="qr-preview" class="qr-preview" data-camera-state="stopped">
                <div class="qr-preview-placeholder">
                    <span class="qr-symbol"><i class="bx bx-qr-scan" aria-hidden="true"></i></span>
                    <p>Select Start Camera and point at the citizen's Health ID QR code.</p>
                </div>
                <div id="qr-reader"></div>
            </div>

            <div class="qr-actions">
                <button type="button" id="start-scanner" class="qr-btn qr-btn-primary" data-ui-action="primary"><i class="bx bx-video" aria-hidden="true"></i> Start Camera</button>
                <button type="button" id="stop-scanner" class="qr-btn qr-btn-secondary" disabled data-ui-action="secondary">Stop Camera</button>
            </div>

            <details class="qr-camera-tips">
                <summary><i class="bx bx-info-circle" aria-hidden="true"></i> Camera access &amp; HTTPS tips <i class="bx bx-chevron-down" aria-hidden="true"></i></summary>
                <p>Allow camera access when your browser asks. Open this portal over HTTPS or use localhost on the same computer. You can also choose a saved image or enter the Health ID manually.</p>
            </details>

            <div class="qr-divider">Or verify another way</div>

            <div class="qr-manual">
                <p id="qr-image-label" class="qr-field-label">Scan a saved QR image</p>
                <label class="qr-image-tile" for="qr-image">
                    <input id="qr-image" type="file" accept="image/*" aria-labelledby="qr-image-label qr-image-action" aria-describedby="qr-image-hint">
                    <span class="qr-symbol"><i class="bx bx-file" aria-hidden="true"></i></span>
                    <span><strong id="qr-image-action">Choose QR image</strong><small id="qr-image-hint">PNG, JPG, or screenshot</small></span>
                    <i class="bx bx-chevron-right" aria-hidden="true"></i>
                </label>
            </div>

            <form id="qr-manual-form" class="qr-manual" data-no-loader="true">
                <label for="manual-token" class="qr-field-label">Manual lookup (if camera is unavailable)</label>
                <div class="qr-token-field">
                    <i class="bx bx-link" aria-hidden="true"></i>
                    <input id="manual-token" type="text" autocomplete="off" spellcheck="false" placeholder="Paste Health ID QR URL or token">
                </div>
                <button type="submit" id="manual-lookup" class="qr-btn qr-btn-primary" data-ui-action="primary"><i class="bx bx-user-check" aria-hidden="true"></i> Find Citizen</button>
            </form>
            <div id="qr-status" class="qr-status" role="status" aria-live="polite" hidden></div>
        </section>

        <section class="qr-panel" aria-labelledby="result-title">
            <div class="qr-panel-heading">
                <h2 id="result-title" tabindex="-1">Citizen Health Information</h2>
                <span class="qr-access"><i class="bx bx-lock-alt" aria-hidden="true"></i> BHW Only</span>
            </div>
            <p class="qr-muted">Personal and medical information is displayed only inside the authenticated BHW portal.</p>

            <div id="qr-empty" class="qr-empty">
                <span class="qr-symbol"><i class="bx bx-id-card" aria-hidden="true"></i></span>
                <strong>No citizen record loaded</strong>
                <p>Scan a Health ID QR code or enter a token above to review authorized health details.</p>
            </div>

            <div id="qr-results" class="qr-results" hidden>
                <div id="citizen-profile"></div>
            </div>
        </section>

        <details id="qr-records-panel" class="qr-panel qr-records-panel" hidden>
            <summary>Health Records and History <i class="bx bx-chevron-down" aria-hidden="true"></i></summary>
            <div id="qr-additional-health" class="qr-profile-fields"></div>
            <section class="qr-section" aria-labelledby="qr-vaccination-title">
                <h3 id="qr-vaccination-title">Vaccination History</h3>
                <div id="vaccination-results"></div>
            </section>
            <section class="qr-section" aria-labelledby="qr-medication-title">
                <h3 id="qr-medication-title">Medication History</h3>
                <div id="medication-results"></div>
            </section>
            <section class="qr-section" aria-labelledby="health-record-title">
                <div class="qr-health-records-heading">
                    <h3 id="health-record-title">Health Records</h3>
                    <button type="button" id="qr-edit-health-records" class="qr-btn qr-btn-secondary" data-ui-action="secondary" aria-controls="diagnosis-entry" aria-expanded="false">Edit</button>
                </div>
                <div id="health-record-results"></div>
                <div id="diagnosis-entry" class="qr-section" hidden></div>
                <div id="qr-record-status" class="qr-status" role="status" hidden></div>
            </section>
        </details>
    </div>
</div>

<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('vendor/html5-qrcode.min.js') }}" integrity="sha384-c9d8RFSL+u3exBOJ4Yp3HUJXS4znl9f+z66d1y54ig+ea249SpqR+w1wyvXz/lk+" crossorigin="anonymous" defer></script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
document.addEventListener('DOMContentLoaded', () => {
    const startButton = document.getElementById('start-scanner');
    const stopButton = document.getElementById('stop-scanner');
    const statusBox = document.getElementById('qr-status');
    const recordStatus = document.getElementById('qr-record-status');
    const scanHeading = document.getElementById('qr-scan-heading');
    const scanPanel = document.getElementById('qr-scan-panel');
    const scanAnother = document.getElementById('qr-scan-another');
    const recordsPanel = document.getElementById('qr-records-panel');
    const profile = document.getElementById('citizen-profile');
    const cameraStatus = document.getElementById('qr-camera-status');
    const preview = document.getElementById('qr-preview');
    const manualInput = document.getElementById('manual-token');
    const manualForm = document.getElementById('qr-manual-form');
    const imageInput = document.getElementById('qr-image');
    const emptyState = document.getElementById('qr-empty');
    const results = document.getElementById('qr-results');
    const editHealthRecords = document.getElementById('qr-edit-health-records');
    const diagnosisEntry = document.getElementById('diagnosis-entry');

    let scanner = null;
    let cameraRunning = false;
    let lookupRequest = null;
    let scanHandled = false;
    let nativeStream = null;
    let nativeVideo = null;
    let nativeDetector = null;
    let nativeFrame = null;
    let currentToken = null;

    const lookupUrlTemplate = @json(route('qr.scanner.lookup', ['token' => 'TOKEN_PLACEHOLDER'], false));

    function setStatus(message = '', type = '', target = statusBox) {
        target.hidden = !message;
        target.textContent = message;
        target.className = 'qr-status' + (type ? ' ' + type : '');
    }

    function showResult(show) {
        scanHeading.hidden = show;
        scanPanel.hidden = show;
        scanAnother.hidden = !show;
        emptyState.hidden = show;
        results.hidden = !show;
        recordsPanel.hidden = !show;
    }

    scanAnother.addEventListener('click', () => {
        lookupRequest?.abort();
        lookupRequest = null;
        currentToken = null;
        recordsPanel.open = false;
        profile.replaceChildren();
        diagnosisEntry.replaceChildren();
        editHealthRecords.onclick = null;
        ['qr-additional-health', 'vaccination-results', 'medication-results', 'health-record-results'].forEach(id => {
            document.getElementById(id).replaceChildren();
        });
        setDiagnosisEditorOpen(false);
        setStatus();
        setStatus('', '', recordStatus);
        showResult(false);
        startButton.focus();
    });

    function setCameraState(state, label) {
        cameraStatus.dataset.state = state;
        cameraStatus.textContent = label;
        preview.dataset.cameraState = state;
    }

    function escapeHtml(value) {
        return String(value ?? 'N/A').replace(/[&<>"']/g, char => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
        }[char]));
    }

    function getToken(rawValue) {
        const value = String(rawValue || '').trim();
        if (/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(value)) {
            return value;
        }

        try {
            const url = new URL(value, window.location.origin);
            const legacyIdMatch = url.pathname.match(/\/citizen\/health-card\/(\d+)(?:\/|$)/i);
            if (legacyIdMatch) return `legacy-id-${legacyIdMatch[1]}`;

            const match = url.pathname.match(/\/(?:citizen\/qr|health-id)\/([0-9a-f-]{36})(?:\/|$)/i);
            return match ? match[1] : null;
        } catch (error) {
            return null;
        }
    }

    function renderTable(columns, rows) {
        if (!rows || rows.length === 0) {
            return '<div class="qr-no-records">No records found.</div>';
        }

        let html = '<div class="qr-table-wrap"><table class="qr-table"><thead><tr>';
        columns.forEach(column => html += `<th>${escapeHtml(column.label)}</th>`);
        html += '</tr></thead><tbody>';

        rows.forEach(row => {
            html += '<tr>';
            columns.forEach(column => html += `<td>${escapeHtml(row[column.key])}</td>`);
            html += '</tr>';
        });

        return html + '</tbody></table></div>';
    }

    function renderCitizen(data) {
        const citizen = data.citizen;
        const initials = `${citizen.first_name || ''} ${citizen.last_name || ''}`.trim()
            .split(/\s+/).map(part => part.charAt(0)).join('').slice(0, 2).toUpperCase();
        const avatar = citizen.photo_url
            ? `<img class="qr-avatar" src="${escapeHtml(citizen.photo_url)}" alt="Citizen photo">`
            : `<div class="qr-avatar" aria-label="No citizen photo">${escapeHtml(initials || '?')}</div>`;

        profile.innerHTML = `
            <div class="qr-profile">
                ${avatar}
                <div>
                    <h3>${escapeHtml(citizen.full_name)}</h3>
                    <div class="qr-verified"><i class="bx bx-check-circle" aria-hidden="true"></i> Verified record found</div>
                    <div class="qr-profile-id">Citizen ID: ${escapeHtml(citizen.id)}</div>
                </div>
            </div>
            <div class="qr-profile-actions">
                <a class="qr-action-link" href="/citizendetails/${encodeURIComponent(citizen.id)}"><i class="bx bx-edit" aria-hidden="true"></i> Edit / Manage Citizen Details</a>
                <a class="qr-action-link secondary" href="/citizen/${encodeURIComponent(citizen.id)}/e-card" target="_blank" rel="noopener"><i class="bx bx-id-card" aria-hidden="true"></i> Open Health Card</a>
            </div>
            <div class="qr-profile-group"><h4>Personal &amp; Contact Details</h4><div class="qr-profile-fields">
                <div class="qr-info-item"><small>Date of birth</small><strong>${escapeHtml(citizen.birth_date)}</strong></div>
                <div class="qr-info-item"><small>Age</small><strong>${escapeHtml(citizen.age)}</strong></div>
                <div class="qr-info-item"><small>Sex</small><strong>${escapeHtml(citizen.sex)}</strong></div>
                <div class="qr-info-item"><small>Purok</small><strong>${escapeHtml(citizen.purok)}</strong></div>
                <div class="qr-info-item"><small>Family ID</small><strong>${escapeHtml(citizen.family_code || 'None')}</strong></div>
                <div class="qr-info-item"><small>Contact number</small><strong>${escapeHtml(citizen.contact_number || 'Not provided')}</strong></div>
            </div></div>
            <div class="qr-profile-group"><h4>Health &amp; Household Profile</h4><div class="qr-profile-fields">
                <div class="qr-info-item"><small>Height</small><strong>${escapeHtml(citizen.height)}${citizen.height && citizen.height !== 'N/A' ? ' cm' : ''}</strong></div>
                <div class="qr-info-item"><small>Weight</small><strong>${escapeHtml(citizen.weight)}${citizen.weight && citizen.weight !== 'N/A' ? ' kg' : ''}</strong></div>
                <div class="qr-info-item"><small>Housing status</small><strong>${escapeHtml(citizen.housing_status)}</strong></div>
                <div class="qr-info-item"><small>Pregnant</small><strong>${escapeHtml(citizen.pregnant)}</strong></div>
            </div></div>`;

        document.getElementById('qr-additional-health').innerHTML = `
            <div class="qr-info-item"><small>Taking pills</small><strong>${escapeHtml(citizen.in_pills)}</strong></div>
            <div class="qr-info-item"><small>Citizen status</small><strong>${escapeHtml(citizen.is_deceased)}</strong></div>`;

        document.getElementById('vaccination-results').innerHTML = renderTable([
            {key: 'vaccine_name', label: 'Vaccine'},
            {key: 'dose_number', label: 'Dose'},
            {key: 'date_administered', label: 'Date'},
            {key: 'administered_by', label: 'Administered by'}
        ], data.vaccinations);

        document.getElementById('medication-results').innerHTML = renderTable([
            {key: 'medicine_name', label: 'Medicine'},
            {key: 'dosage', label: 'Dosage'},
            {key: 'quantity_dispensed', label: 'Quantity'},
            {key: 'date_dispensed', label: 'Date'}
        ], data.medications);

        document.getElementById('health-record-results').innerHTML = renderTable([
            {key: 'diagnosis', label: 'Diagnosis'},
            {key: 'record_date', label: 'Record date'},
            {key: 'comments', label: 'Notes'}
        ], data.health_records);

        diagnosisEntry.replaceChildren();
        setDiagnosisEditorOpen(false);
        editHealthRecords.onclick = () => {
            if (!diagnosisEntry.hasChildNodes()) renderDiagnosisForm(citizen.id);
            setDiagnosisEditorOpen(diagnosisEntry.hidden);
            if (!diagnosisEntry.hidden) document.getElementById('qr-diagnosis').focus();
        };
    }

    function setDiagnosisEditorOpen(open) {
        diagnosisEntry.hidden = !open;
        editHealthRecords.setAttribute('aria-expanded', String(open));
        editHealthRecords.textContent = open ? 'Close' : 'Edit';
    }

    function renderDiagnosisForm(citizenId) {
        diagnosisEntry.innerHTML = `
            <div class="qr-detail-group">
                <h4>Add Diagnosis / Health Record</h4>
                <form id="qr-diagnosis-form" class="qr-diagnosis-form">
                    <input type="hidden" name="citizen_id" value="${escapeHtml(citizenId)}">
                    <div><label for="qr-diagnosis">Diagnosis *</label><input id="qr-diagnosis" name="diagnosis" data-medical-autocomplete="diagnosis" required maxlength="255" placeholder="Enter diagnosis"></div>
                    <div><label for="qr-record-date">Record date *</label><input id="qr-record-date" name="record_date" type="date" required value="${new Date().toISOString().slice(0,10)}"></div>
                    <div class="full"><label for="qr-comments">Notes / Comments</label><textarea id="qr-comments" name="comments" placeholder="Symptoms, notes, or follow-up instructions"></textarea></div>
                    <div class="full"><button class="qr-btn qr-btn-primary" type="submit" id="qr-save-diagnosis" data-ui-action="primary">Save Diagnosis</button></div>
                </form>
            </div>`;
        document.getElementById('qr-diagnosis-form').addEventListener('submit', saveDiagnosis);
    }

    async function saveDiagnosis(event) {
        event.preventDefault();
        const form = event.currentTarget;
        const button = document.getElementById('qr-save-diagnosis');
        button.disabled = true; button.textContent = 'Saving...';
        try {
            const response = await fetch(@json(route('qr.scanner.diagnosis.store')), {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': @json(csrf_token()) },
                credentials: 'same-origin',
                body: new FormData(form)
            });
            const payload = await response.json();
            if (!diagnosisEntry.contains(form)) return;
            if (!response.ok) throw new Error(payload.message || Object.values(payload.errors || {}).flat().join(' ') || 'Unable to save diagnosis.');
            setStatus('Diagnosis saved. Refreshing the health record…', 'success', recordStatus);
            if (await lookupCitizen(currentToken, true)) {
                setStatus('Diagnosis saved.', 'success', recordStatus);
                editHealthRecords.focus();
            }
        } catch (error) {
            if (diagnosisEntry.contains(form)) setStatus(error.message || 'Unable to save diagnosis.', 'error', recordStatus);
        } finally {
            button.disabled = false; button.textContent = 'Save Diagnosis';
        }
    }

    async function lookupCitizen(rawValue, refresh = false) {
        if (lookupRequest) return;
        const token = getToken(rawValue);

        if (!token) {
            setStatus('Invalid QR content. Scan a Health ID QR code or enter a valid token.', 'error');
            return;
        }

        const request = new AbortController();
        lookupRequest = request;
        if (!refresh) setStatus('Checking the QR code against the citizen database...');
        try {
            const lookupUrl = lookupUrlTemplate.replace('TOKEN_PLACEHOLDER', encodeURIComponent(token));
            const response = await fetch(lookupUrl, {
                method: 'GET',
                loader: true,
                signal: request.signal,
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            });

            let payload = {};
            try { payload = await response.json(); } catch (error) {}

            if (!response.ok) {
                throw new Error(payload.message || (response.status === 404
                    ? 'No citizen record matches this QR code.'
                    : 'Unable to verify this QR code. Please try again.'));
            }

            if (request.signal.aborted) return false;
            if (!refresh && cameraRunning) await stopCamera(false);
            currentToken = token;
            renderCitizen(payload);
            if (!refresh) {
                showResult(true);
                document.getElementById('result-title').focus();
            }
            manualInput.value = '';
            return true;
        } catch (error) {
            if (!request.signal.aborted) {
                setStatus(error.message || 'An unexpected error occurred while checking the QR code.', 'error', refresh ? recordStatus : statusBox);
            }
            return false;
        } finally {
            if (lookupRequest === request) lookupRequest = null;
        }
    }

    async function stopCamera(showMessage = true) {
        if (scanner && cameraRunning) {
            try { await scanner.stop(); } catch (error) {}
            try { await scanner.clear(); } catch (error) {}
        }
        if (nativeFrame !== null) {
            cancelAnimationFrame(nativeFrame);
            nativeFrame = null;
        }
        if (nativeStream) {
            nativeStream.getTracks().forEach(track => track.stop());
            nativeStream = null;
        }
        if (nativeVideo) {
            nativeVideo.srcObject = null;
            nativeVideo.remove();
            nativeVideo = null;
        }
        cameraRunning = false;
        startButton.disabled = false;
        stopButton.disabled = true;
        setCameraState('stopped', 'Camera stopped');
        if (showMessage) setStatus();
    }

    async function startNativeCamera() {
        if (!('BarcodeDetector' in window)) return false;

        const formats = await BarcodeDetector.getSupportedFormats();
        if (!formats.includes('qr_code')) return false;

        nativeDetector = new BarcodeDetector({ formats: ['qr_code'] });
        nativeStream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: 'environment' } },
            audio: false
        });
        nativeVideo = document.createElement('video');
        nativeVideo.autoplay = true;
        nativeVideo.muted = true;
        nativeVideo.playsInline = true;
        nativeVideo.style.width = '100%';
        nativeVideo.style.display = 'block';
        nativeVideo.srcObject = nativeStream;
        document.getElementById('qr-reader').replaceChildren(nativeVideo);
        await nativeVideo.play();

        cameraRunning = true;
        startButton.disabled = true;
        stopButton.disabled = false;
        setCameraState('active', 'Camera active');

        const scanFrame = async () => {
            if (!cameraRunning || !nativeVideo || !nativeDetector) return;

            try {
                const detections = await nativeDetector.detect(nativeVideo);
                if (detections.length && !scanHandled) {
                    scanHandled = true;
                    const decodedText = detections[0].rawValue;
                    await stopCamera(false);
                    await lookupCitizen(decodedText);
                    return;
                }
            } catch (error) {
                setStatus('Unable to read the camera image. Try adjusting the QR code or use the saved-image option.', 'error');
                await stopCamera(false);
                return;
            }

            nativeFrame = requestAnimationFrame(scanFrame);
        };

        nativeFrame = requestAnimationFrame(scanFrame);
        return true;
    }

    startButton.addEventListener('click', async () => {
        if (!window.isSecureContext) {
            setStatus('Camera access requires HTTPS, except on localhost. On another device, open this site over HTTPS or use image/manual lookup.', 'error');
            return;
        }

        if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
            setStatus('This browser does not provide camera access. Use HTTPS, update the browser, or scan a saved QR image below.', 'error');
            return;
        }

        startButton.disabled = true;
        scanHandled = false;
        setStatus();
        setCameraState('starting', 'Starting camera');

        try {
            const nativeStarted = await startNativeCamera();
            if (!nativeStarted) {
                if (typeof Html5Qrcode === 'undefined') {
                    throw new Error('This browser has no built-in QR scanner and the fallback scanner library could not load. Use a current Chrome/Edge browser or scan an image/manual token.');
                }

                scanner = new Html5Qrcode('qr-reader');
                await scanner.start(
                    { facingMode: 'environment' },
                    {
                        fps: 10,
                        qrbox: (width, height) => {
                            const size = Math.min(230, Math.floor(Math.min(width, height) * .75));
                            return { width: size, height: size };
                        },
                        aspectRatio: 1.0
                    },
                    async decodedText => {
                        if (lookupRequest || scanHandled) return;
                        scanHandled = true;
                        await stopCamera(false);
                        await lookupCitizen(decodedText);
                    },
                    () => {}
                );
                cameraRunning = true;
                stopButton.disabled = false;
                startButton.disabled = true;
                setCameraState('active', 'Camera active');
            }
            if (!results.hidden) await stopCamera(false);
        } catch (error) {
            await stopCamera(false);
            const errorName = error?.name || '';
            const message = errorName === 'NotAllowedError' || errorName === 'PermissionDeniedError'
                ? 'Camera permission was denied. Allow camera access for this website in the browser address-bar settings, then try again.'
                : errorName === 'NotFoundError' || errorName === 'DevicesNotFoundError'
                    ? 'No camera was found on this device. Use the saved QR image option below.'
                    : errorName === 'NotReadableError' || errorName === 'TrackStartError'
                        ? 'The camera is busy or unavailable. Close other camera apps and try again.'
                        : error.message || 'Unable to start the camera. Confirm this page uses HTTPS and that the browser allows camera access.';
            setStatus(message, 'error');
        }
    });

    stopButton.addEventListener('click', () => stopCamera());
    imageInput.addEventListener('change', async event => {
        const file = event.target.files?.[0];
        if (!file) return;

        try {
            if (cameraRunning) await stopCamera(false);
            if ('BarcodeDetector' in window && typeof createImageBitmap === 'function') {
                const bitmap = await createImageBitmap(file);
                try {
                    const detector = new BarcodeDetector({ formats: ['qr_code'] });
                    const detections = await detector.detect(bitmap);
                    if (detections.length) {
                        await lookupCitizen(detections[0].rawValue);
                        return;
                    }
                } finally {
                    bitmap.close();
                }
                throw new Error('The selected image does not contain a readable QR code.');
            }

            if (typeof Html5Qrcode === 'undefined') {
                throw new Error('Image scanning is unavailable in this browser while offline. Use Chrome/Edge or enter the QR token manually.');
            }

            scanner = new Html5Qrcode('qr-reader');
            setStatus('Reading the selected QR image...');
            const decodedText = await scanner.scanFile(file, false);
            await scanner.clear();
            await lookupCitizen(decodedText);
        } catch (error) {
            setStatus(error.message || 'The selected image does not contain a readable Health ID QR code.', 'error');
        } finally {
            imageInput.value = '';
        }
    });
    manualForm.addEventListener('submit', event => {
        event.preventDefault();
        lookupCitizen(manualInput.value);
    });

    window.addEventListener('pagehide', () => {
        if (scanner && cameraRunning) scanner.stop().catch(() => {});
    });
});
</script>
@endsection
