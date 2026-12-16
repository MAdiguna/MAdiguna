<?php
helper('permission');

$tenderInformation = is_array($tenderInformation ?? null) ? $tenderInformation : [];
$mergedAnalysis = is_array($mergedAnalysis ?? null) ? $mergedAnalysis : [];
$package = is_array($package ?? null) ? $package : [];


$scenarioList = is_array($scenarioList ?? null) ? $scenarioList : [];
$activeScenario = is_array($activeScenario ?? null) ? $activeScenario : [];
$activeScenarioId = trim((string) ($activeScenarioId ?? $activeScenario['id'] ?? $activeScenario['scenario_id'] ?? ''));
$activeScenarioLabel = '';
foreach ([$activeScenario['label'] ?? null, $activeScenario['nama'] ?? null] as $scenarioLabelCandidate) {
    if (is_string($scenarioLabelCandidate) || is_numeric($scenarioLabelCandidate)) {
        $activeScenarioLabel = trim((string) $scenarioLabelCandidate);
        if ($activeScenarioLabel !== '') {
            break;
        }
    }
}

if ($activeScenarioLabel === '' && $activeScenarioId !== '') {
    foreach ($scenarioList as $scenarioOption) {
        if (!is_array($scenarioOption)) {
            continue;
        }

        $optionId = (string) ($scenarioOption['id'] ?? $scenarioOption['scenario_id'] ?? '');

        if ($optionId === $activeScenarioId) {
            $scenarioLabelValue = $scenarioOption['label'] ?? $scenarioOption['nama'] ?? $activeScenarioId;
            $activeScenarioLabel = (is_string($scenarioLabelValue) || is_numeric($scenarioLabelValue))
                ? trim((string) $scenarioLabelValue)
                : $activeScenarioId;
            break;
        }
    }
}

$userName = session()->get('name') ?? 'Pengguna';
$roleName = session()->get('role_name') ?? 'User';


/**
 * Mengubah nilai hasil ekstraksi menjadi teks dengan aman.
 * Mendukung string, angka, dan array bertingkat.
 */
$normalizeDisplayText = null;

$normalizeDisplayText = static function ($value) use (&$normalizeDisplayText): string {
    if (is_string($value) || is_numeric($value)) {
        return trim((string) $value);
    }

    if (!is_array($value)) {
        return '';
    }

    $preferredKeys = [
        'nama_pekerjaan',
        'package_name',
        'nama',
        'name',
        'judul',
        'uraian',
        'value',
        'text',
    ];

    foreach ($preferredKeys as $key) {
        if (array_key_exists($key, $value)) {
            $text = $normalizeDisplayText($value[$key]);

            if ($text !== '') {
                return $text;
            }
        }
    }

    foreach ($value as $item) {
        $text = $normalizeDisplayText($item);

        if ($text !== '') {
            return $text;
        }
    }

    return '';
};

/**
 * Membagi lingkup pekerjaan berdasarkan gedung.
 * Tidak mengunci pembagian berdasarkan nama paket tertentu.
 */
$buildScopeGroups = static function ($scopeItems, string $jobName = '') use ($normalizeDisplayText): array {
    $items = is_array($scopeItems) ? array_values($scopeItems) : [];
    $normalized = [];

    foreach ($items as $item) {
        if (is_array($item)) {
            $name = $normalizeDisplayText(
                $item['nama']
                ?? $item['name']
                ?? $item['uraian']
                ?? $item['deskripsi']
                ?? ''
            );

            if ($name === '') {
                continue;
            }

            $normalized[] = [
                'nama' => $name,
                'sumber' => is_array($item['sumber'] ?? null)
                    ? $item['sumber']
                    : [],
            ];
        } else {
            $name = $normalizeDisplayText($item);

            if ($name !== '') {
                $normalized[] = [
                    'nama' => $name,
                    'sumber' => [],
                ];
            }
        }
    }

    $isOfficeLabPackage = preg_match('/laboratorium/i', $jobName)
        && preg_match('/gedung\s+kantor|kantor/i', $jobName);

    if ($isOfficeLabPackage && count($normalized) > 70) {
        return [
            [
                'title' => 'Gedung Kantor',
                'subtitle' => 'Kelompok pekerjaan gedung kantor',
                'items' => array_slice($normalized, 0, 70),
            ],
            [
                'title' => 'Gedung Laboratorium',
                'subtitle' => 'Kelompok pekerjaan gedung laboratorium',
                'items' => array_slice($normalized, 70),
            ],
        ];
    }

    return [[
        'title' => 'Lingkup Pekerjaan',
        'subtitle' => 'Rincian pekerjaan yang berhasil diidentifikasi dari dokumen',
        'items' => $normalized,
    ]];
};

/**
 * Ambil nama pekerjaan dari sumber yang tersedia.
 */
$displayJobName = '';

$jobNameCandidates = [
    $tenderInformation['nama_pekerjaan'] ?? null,
    $mergedAnalysis['informasi']['nama_pekerjaan'] ?? null,
    $package['package_name'] ?? null,
];

foreach ($jobNameCandidates as $candidate) {
    $displayJobName = $normalizeDisplayText($candidate);

    if ($displayJobName !== '') {
        break;
    }
}

$documentScopeGroups = $buildScopeGroups(
    $tenderInformation['lingkup_pekerjaan'] ?? [],
    $displayJobName
);

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title ?? 'Bedah Tender') ?> - SISFO TENDER AI</title>
    <link rel="stylesheet" href="<?= base_url('assets/css/dashboard.css') ?>?v=4">
    <link rel="stylesheet" href="<?= base_url('assets/css/tender-analysis.css') ?>?v=7">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet"/>
    <style>
        .scope-groups-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px;margin-top:14px;align-items:start}
        .scope-group-card{min-width:0;border:1px solid #dbe5ef;border-radius:14px;background:#fff;overflow:hidden;box-shadow:0 3px 12px rgba(15,23,42,.045)}
        .scope-group-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:15px 17px;background:linear-gradient(135deg,#f0fdfa,#f8fafc);border-bottom:1px solid #dbe5ef}
        .scope-group-head h5{margin:0;color:#0f3b4a;font-size:15px;font-weight:750}
        .scope-group-head p{margin:4px 0 0;color:#64748b;font-size:12px}
        .scope-group-count{flex:0 0 auto;padding:5px 9px;border-radius:999px;background:#ccfbf1;color:#0f766e;font-size:11px;font-weight:750;white-space:nowrap}
        .scope-group-list{list-style:none!important;counter-reset:scope-counter;margin:0!important;padding:8px 16px 12px!important}
        .scope-group-list li{counter-increment:scope-counter;display:grid;grid-template-columns:28px minmax(0,1fr);gap:10px;padding:10px 0;border-bottom:1px solid #edf2f7;color:#334155;font-size:13px;line-height:1.55;overflow-wrap:anywhere}
        .scope-group-list li:last-child{border-bottom:0}
        .scope-group-list li:before{content:counter(scope-counter);display:flex;align-items:center;justify-content:center;width:25px;height:25px;border-radius:8px;background:#eff6ff;color:#1d4ed8;font-size:11px;font-weight:750}
        .scope-empty{padding:16px;color:#64748b;font-size:13px}
        @media(max-width:900px){.scope-groups-grid{grid-template-columns:1fr}}

        /* Select2 khusus form Verifikasi Checklist Administrasi */
        /* Tata letak seluruh kontrol form checklist administrasi */
        details form[action*="save-admin-checklist-verification"] {
            display: flex;
            flex-direction: column;
            gap: 12px;
            width: 100%;
        }
        details form[action*="save-admin-checklist-verification"] .verification-field {
            display: flex;
            flex-direction: column;
            gap: 6px;
            width: 100%;
            min-width: 0;
        }
        details form[action*="save-admin-checklist-verification"] .verification-field > label {
            display: block;
            margin: 0;
            color: #334155;
            font-size: 12px;
            line-height: 1.5;
            font-weight: 700;
        }
        details form[action*="save-admin-checklist-verification"] textarea[name="notes"] {
            display: block;
            width: 100% !important;
            min-width: 100%;
            max-width: 100%;
            min-height: 104px;
            padding: 11px 12px;
            box-sizing: border-box;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: #fff;
            color: #334155;
            font: inherit;
            font-size: 13px;
            line-height: 1.55;
            resize: vertical;
            outline: none;
            transition: border-color .18s ease, box-shadow .18s ease;
        }
        details form[action*="save-admin-checklist-verification"] textarea[name="notes"]::placeholder {
            color: #94a3b8;
        }
        details form[action*="save-admin-checklist-verification"] textarea[name="notes"]:focus {
            border-color: #0d9488;
            box-shadow: 0 0 0 3px rgba(13,148,136,.13);
        }
        details form[action*="save-admin-checklist-verification"] .verification-actions {
            display: flex;
            justify-content: flex-start;
            width: 100%;
            margin-top: 1px;
        }
        details form[action*="save-admin-checklist-verification"] .verification-save {
            min-height: 38px;
            padding: 8px 16px;
            border: 0;
            border-radius: 8px;
            background: #0f766e;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: background .18s ease, transform .18s ease;
        }
        details form[action*="save-admin-checklist-verification"] .verification-save:hover {
            background: #115e59;
        }
        details form[action*="save-admin-checklist-verification"] .verification-save:focus-visible {
            outline: 3px solid rgba(13,148,136,.25);
            outline-offset: 2px;
        }

        .verification-save.is-loading {
            opacity: .82;
            cursor: wait;
            pointer-events: none;
        }
        .verification-save .save-spinner {
            display: inline-block;
            width: 13px;
            height: 13px;
            margin-right: 7px;
            vertical-align: -2px;
            border: 2px solid rgba(255,255,255,.45);
            border-top-color: #fff;
            border-radius: 50%;
            animation: adminChecklistSpin .7s linear infinite;
        }
        @keyframes adminChecklistSpin { to { transform: rotate(360deg); } }

        .tender-document-category-select2 + .select2-container {
            width: 100% !important;
            display: block;
        }
        .tender-document-category-select2 + .select2-container .select2-selection--single {
            min-height: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: #fff;
            padding: 0 8px;
            box-sizing: border-box;
        }
        .tender-document-category-select2 + .select2-container .select2-selection__rendered {
            color: #334155;
            line-height: 40px;
            padding-left: 4px;
            padding-right: 24px;
        }
        .tender-document-category-select2 + .select2-container .select2-selection__arrow {
            height: 40px;
            right: 8px;
        }
        .admin-checklist-status-select2 + .select2-container {
            width: 100% !important;
            display: block;
        }
        .admin-checklist-status-select2 + .select2-container .select2-selection--single {
            min-height: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: #fff;
            padding: 0 8px;
            box-sizing: border-box;
        }
        .admin-checklist-status-select2 + .select2-container .select2-selection__rendered {
            color: #334155;
            line-height: 40px;
            padding-left: 4px;
            padding-right: 24px;
        }
        .admin-checklist-status-select2 + .select2-container .select2-selection__arrow {
            height: 40px;
            right: 8px;
        }
        .select2-container--default .select2-results__option--highlighted[aria-selected] {
            background: #0d9488;
        }
        .select2-container--default .select2-results__option[aria-selected=true] {
            background: #ccfbf1;
            color: #0f3b4a;
        }
    </style>
</head>
<body>
    <?= view('partials/sidebar') ?>
    <main class="main">
        <header class="topbar">
            <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Buka menu" aria-expanded="false">☰</button>
            <div class="page-heading">
                <h1 class="page-title">Bedah Tender</h1>
                <p class="page-subtitle">Analisis dokumen tender dengan bantuan AI</p>
            </div>
            <div class="user-area">
                <div class="user-avatar"><?= esc(strtoupper(substr($userName, 0, 1))) ?></div>
                <div class="user-info">
                    <div class="user-name"><?= esc($userName) ?></div>
                    <div class="user-role"><?= esc($roleName) ?></div>
                </div>
                <form action="<?= site_url('logout') ?>" method="post">
                    <?= csrf_field() ?>
                    <button type="submit" class="logout-btn">Keluar</button>
                </form>
            </div>
        </header>

        <div class="content tender-page">
            <section class="tender-welcome">
                <div>
                    <h2>Bedah Tender dengan SISFO TENDER AI</h2>
                    <p>Unggah dokumen tender untuk membantu mengidentifikasi persyaratan administrasi, kualifikasi, tenaga ahli, peralatan, serta kebutuhan dokumen pendukung.</p>
                </div>
            </section>

            <section class="tender-section-title">
                <div>
                    <h3>Analisis Dokumen Tender</h3>
                    <p>Mulai dengan mengunggah dokumen tender dalam format PDF.</p>
                </div>
            </section>

            <section class="tender-upload-panel">
                <?php if (session()->getFlashdata('success')): ?>
                    <div style="padding:12px 15px;margin-bottom:15px;background:#eaf8ef;border:1px solid #b9e5c7;border-radius:8px;color:#176b35;" class="tender-flash-success">
                        <?= esc(session()->getFlashdata('success')) ?>
                    </div>
                <?php endif; ?>

                <?php if (session()->getFlashdata('warning')): ?>
                    <div style="padding:12px 15px;margin-bottom:15px;background:#fff8e8;border:1px solid #f2dfb5;border-radius:8px;color:#946200;">
                        <?= esc(session()->getFlashdata('warning')) ?>
                    </div>
                <?php endif; ?>

                <?php if (session()->getFlashdata('error')): ?>
                    <div style="padding:12px 15px;margin-bottom:15px;background:#fff0f0;border:1px solid #f0c4c4;border-radius:8px;color:#a12626;" class="tender-flash-error">
                        <?= esc(session()->getFlashdata('error')) ?>
                    </div>
                <?php endif; ?>


                <form action="<?= site_url('tender-analysis/upload') ?>"
                      method="post"
                      enctype="multipart/form-data"
                      id="tenderUploadForm">

                    <?= csrf_field() ?>

                    <?php if ($activeScenarioId !== ''): ?>
                        <input type="hidden" name="skenario" value="<?= esc($activeScenarioId) ?>">
                    <?php endif; ?>

                    <?php if (!empty($package['id'])): ?>
                        <input type="hidden"
                               name="package_id"
                               value="<?= (int) $package['id'] ?>">
                    <?php endif; ?>

                    <div class="tender-upload-area">

                        <div class="tender-upload-icon">
                            <span>↑</span>
                        </div>

                        <h4>Unggah Dokumen Tender</h4>

                        <p>
                            Unggah satu atau beberapa dokumen PDF.
                            Setiap dokumen dapat memiliki kategori berbeda.
                        </p>

                        <input type="file"
                               id="tenderDocument"
                               name="tender_documents[]"
                               accept=".pdf,application/pdf"
                               multiple
                               required>

                        <p id="selectedTenderFile"
                           class="tender-muted"
                           style="margin-top:10px;">
                            Belum ada dokumen dipilih.
                        </p>

                        <div id="tenderDocumentCategories"
                             style="width:100%;max-width:650px;margin:15px auto 0;text-align:left;">
                        </div>

                        <p class="tender-muted">
                            Format PDF, maksimal 20 MB per dokumen.
                            Pastikan dokumen dapat dibaca dengan jelas.
                        </p>

                        <button type="submit"
                                class="tender-primary-btn"
                                id="tenderUploadButton"
                                style="margin-top:12px;">
                            Unggah dan Analisis Dokumen
                        </button>

                    </div>
                </form>
            </section>

            <?php
                $analysisGenerated = (bool) ($analysisGenerated ?? false);
                $analysisStale = (bool) ($analysisStale ?? false);
                $analysisGeneratedAt = $analysisGeneratedAt ?? null;
                $generationTableReady = (bool) ($generationTableReady ?? false);
            ?>



            <?php
                $documents = $documents ?? [];
                $documentCategories = $documentCategories ?? [];

                $latestDocument = $latestDocument ?? null;
                $olderDocuments = $olderDocuments ?? [];

                $documentCurrentPage = max(1, (int) ($documentCurrentPage ?? 1));
                $documentTotalPages = max(1, (int) ($documentTotalPages ?? 1));
                $documentPerPage = max(1, (int) ($documentPerPage ?? 10));
                $documentTotalPrevious = max(0, (int) ($documentTotalPrevious ?? 0));

                $totalStoredDocuments = $latestDocument
                    ? $documentTotalPrevious + 1
                    : 0;

                $extractionLabels = [
                    'pending'    => 'Menunggu Ekstraksi',
                    'processing' => 'Sedang Diekstrak',
                    'success'    => 'Ekstraksi Berhasil',
                    'failed'     => 'Ekstraksi Gagal',
                ];

                $analysisLabels = [
                    'pending'    => 'Belum Dianalisis',
                    'processing' => 'Sedang Dianalisis',
                    'completed'  => 'Analisis Selesai',
                    'failed'     => 'Analisis Gagal',
                ];

                /*
                 * URL analisis dokumen.
                 */
                $buildDocumentUrl = static function (int $documentId) use ($packageId, $activeScenarioId) {
                    $params = [];

                    if ((int) ($packageId ?? 0) > 0) {
                        $params['package_id'] = (int) $packageId;
                    }
                    $params['document_id'] = $documentId;

                    if ($activeScenarioId !== '') {
                        $params['skenario'] = $activeScenarioId;
                    }

                    return site_url('tender-analysis') . '?' . http_build_query($params);
                };

                /*
                 * URL pagination.
                 *
                 * Sengaja tidak menyertakan document_id agar
                 * perpindahan halaman tidak otomatis membuka analisis.
                 */
                $buildHistoryPageUrl = static function (int $page) use ($packageId, $activeScenarioId) {
                    $params = [];

                    if ((int) ($packageId ?? 0) > 0) {
                        $params['package_id'] = (int) $packageId;
                    }

                    if ($page > 1) {
                        $params['document_page'] = $page;
                    }

                    if ($activeScenarioId !== '') {
                        $params['skenario'] = $activeScenarioId;
                    }

                    return site_url('tender-analysis') . (
                        !empty($params) ? '?' . http_build_query($params) : ''
                    );
                };

                /*
                 * Nomor urut dokumen pada halaman aktif.
                 */
                $olderStartNumber = (($documentCurrentPage - 1) * $documentPerPage) + 2;

                /*
                 * Rentang halaman yang ditampilkan.
                 */
                $paginationStart = max(1, $documentCurrentPage - 2);
                $paginationEnd = min(
                    $documentTotalPages,
                    $documentCurrentPage + 2
                );
            ?>

            <style>
                .sipro-analysis-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:18px 0 14px;padding:6px;background:#eef4f8;border:1px solid #dbe5ef;border-radius:12px}
                .sipro-analysis-tab{appearance:none;border:0;border-radius:8px;padding:11px 17px;background:transparent;color:#475569;font-size:12px;font-weight:800;cursor:pointer}
                .sipro-analysis-tab[aria-selected="true"]{background:#0f766e;color:#fff;box-shadow:0 2px 7px rgba(15,118,110,.18)}
                .sipro-analysis-pane[hidden]{display:none!important}
                .sipro-analysis-pane{min-width:0}
            </style>
            <div class="sipro-analysis-tabs" role="tablist" aria-label="Navigasi hasil analisis tender">
                <button type="button" class="sipro-analysis-tab" id="siproTabAnalisis" role="tab" aria-controls="siproPaneAnalisis" aria-selected="true">Analisis Tender</button>
                <button type="button" class="sipro-analysis-tab" id="siproTabHasil" role="tab" aria-controls="siproPaneHasil" aria-selected="false">Hasil Analisa</button>
            </div>
            <div class="sipro-analysis-pane" id="siproPaneAnalisis" role="tabpanel" aria-labelledby="siproTabAnalisis">
            <section class="tender-result-card">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin-bottom:18px;">
                    <div>
                        <h4 style="margin-bottom:5px;">Dokumen Tender Terbaru</h4>
                        <p style="margin:0;">Dokumen terakhir yang diunggah dalam konteks tender ini.</p>
                    </div>
                    <span class="tender-analysis-status">
                        <?= number_format($totalStoredDocuments, 0, ',', '.') ?> Dokumen Tersimpan
                    </span>
                </div>

                <?php if ($latestDocument): ?>

                    <?php
                        $itemCategory = $latestDocument['document_category'] ?? 'other';
                        $extractionStatus = $latestDocument['extraction_status'] ?? 'pending';
                        $analysisStatus = $latestDocument['analysis_status'] ?? 'pending';

                        $extractionClass = $extractionStatus === 'success'
                            ? 'tender-status-ok'
                            : ($extractionStatus === 'failed'
                                ? 'tender-status-danger'
                                : 'tender-status-warning');

                        $analysisClass = $analysisStatus === 'completed'
                            ? 'tender-status-ok'
                            : ($analysisStatus === 'failed'
                                ? 'tender-status-danger'
                                : 'tender-status-warning');

                        $documentUrl = $buildDocumentUrl(
                            (int) $latestDocument['id']
                        );
                    ?>

                    <!-- DOKUMEN TERBARU -->
                    <div style="padding:18px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;">
                        <div style="font-weight:600;color:#10243a;margin-bottom:12px;overflow-wrap:anywhere;">
                            <?= esc($latestDocument['original_name']) ?>
                        </div>
                        <div style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:15px;">
                            <span class="tender-status tender-status-warning">
                                <?= esc($documentCategories[$itemCategory] ?? 'Dokumen Lainnya') ?>
                            </span>
                            <span class="tender-status <?= esc($extractionClass) ?>">
                                <?= esc($extractionLabels[$extractionStatus] ?? $extractionStatus) ?>
                            </span>
                            <span class="tender-status <?= esc($analysisClass) ?>">
                                <?= esc($analysisLabels[$analysisStatus] ?? $analysisStatus) ?>
                            </span>
                        </div>

                        <p class="tender-muted" style="margin-bottom:15px;">
                            Versi <?= (int) ($latestDocument['document_version'] ?? 1) ?>
                            &nbsp; | &nbsp;
                            <?= esc($latestDocument['page_count'] ?? '-') ?> halaman
                        </p>

                        <a
                            href="<?= esc($documentUrl) ?>"
                            class="tender-primary-btn"
                            style="display:inline-block;text-decoration:none;text-align:center;"
                        >
                            Lihat Analisis
                        </a>
                    </div>

                    <!-- RIWAYAT DOKUMEN SEBELUMNYA -->
                    <?php if ($documentTotalPrevious > 0): ?>
                        <details class="tender-document-history" style="margin-top:15px;">
                            <summary style="cursor:pointer;color:#0d9488;font-weight:600;padding:12px 15px;background:#f0fdfa;border:1px solid #ccfbf1;border-radius:8px;">

                                <i class="fas fa-history" style="margin-right:6px;"></i>

                                Dokumen Sebelumnya
                                (<?= number_format($documentTotalPrevious, 0, ',', '.') ?> dokumen)

                            </summary>

                            <div style="margin-top:15px;">
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px;">
                                    <span class="tender-muted">
                                        Menampilkan
                                        <?= count($olderDocuments) > 0 ? $olderStartNumber : 0 ?>
                                        -
                                        <?= count($olderDocuments) > 0
                                            ? $olderStartNumber + count($olderDocuments) - 1
                                            : 0 ?>
                                        dari
                                        <?= number_format($documentTotalPrevious, 0, ',', '.') ?>
                                        dokumen sebelumnya
                                    </span>
                                    <span class="tender-muted">
                                        Halaman <?= $documentCurrentPage ?>
                                        dari <?= $documentTotalPages ?>
                                    </span>
                                </div>
                                <div style="overflow-x:auto;">
                                    <table class="tender-result-table">
                                        <thead>
                                            <tr>
                                                <th>No.</th>
                                                <th>Nama Dokumen</th>
                                                <th>Kategori</th>
                                                <th>Versi</th>
                                                <th>Status Ekstraksi</th>
                                                <th>Status Analisis</th>
                                                <th>Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($olderDocuments as $index => $item): ?>

                                                <?php
                                                    $category = $item['document_category'] ?? 'other';
                                                    $extract = $item['extraction_status'] ?? 'pending';
                                                    $analysis = $item['analysis_status'] ?? 'pending';

                                                    $extractClass = $extract === 'success'
                                                        ? 'tender-status-ok'
                                                        : ($extract === 'failed'
                                                            ? 'tender-status-danger'
                                                            : 'tender-status-warning');

                                                    $analysisStatusClass = $analysis === 'completed'
                                                        ? 'tender-status-ok'
                                                        : ($analysis === 'failed'
                                                            ? 'tender-status-danger'
                                                            : 'tender-status-warning');

                                                    $url = $buildDocumentUrl(
                                                        (int) $item['id']
                                                    );
                                                ?>

                                                <tr>
                                                    <td>
                                                        <?= $olderStartNumber + $index ?>
                                                    </td>
                                                    <td>
                                                        <strong>
                                                            <?= esc($item['original_name']) ?>
                                                        </strong>
                                                    </td>
                                                    <td>
                                                        <?= esc($documentCategories[$category] ?? 'Dokumen Lainnya') ?>
                                                    </td>
                                                    <td>
                                                        v<?= (int) ($item['document_version'] ?? 1) ?>
                                                    </td>
                                                    <td>
                                                        <span class="tender-status <?= esc($extractClass) ?>">
                                                            <?= esc($extractionLabels[$extract] ?? $extract) ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <span class="tender-status <?= esc($analysisStatusClass) ?>">
                                                            <?= esc($analysisLabels[$analysis] ?? $analysis) ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <a
                                                            href="<?= esc($url) ?>"
                                                            class="tender-primary-btn"
                                                            style="display:inline-flex;align-items:center;justify-content:center;text-decoration:none;padding:5px 9px;font-size:11px;line-height:1.2;min-width:0;"
                                                        >
                                                            Buka
                                                        </a>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- NAVIGASI PAGINATION -->
                                <?php if ($documentTotalPages > 1): ?>
                                    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-top:18px;padding-top:15px;border-top:1px solid #e2e8f0;">
                                        <div style="display:flex;gap:7px;flex-wrap:wrap;">
                                            <?php if ($documentCurrentPage > 1): ?>
                                                <a
                                                    href="<?= esc($buildHistoryPageUrl($documentCurrentPage - 1)) ?>"
                                                    class="tender-primary-btn"
                                                    style="display:inline-flex;align-items:center;gap:5px;text-decoration:none;padding:5px 8px;font-size:11px;line-height:1.2;min-width:0;"
                                                >
                                                    <i class="fas fa-chevron-left"></i>
                                                    Prev
                                                </a>
                                            <?php endif; ?>
                                            <?php for ($page = $paginationStart; $page <= $paginationEnd; $page++): ?>
                                                <a
                                                    href="<?= esc($buildHistoryPageUrl($page)) ?>"
                                                    style="
                                                        display:inline-flex;
                                                        align-items:center;
                                                        justify-content:center;
                                                        min-width:36px;
                                                        height:36px;
                                                        padding:0 10px;
                                                        border-radius:7px;
                                                        text-decoration:none;
                                                        font-size:13px;
                                                        font-weight:600;
                                                        border:1px solid <?= $page === $documentCurrentPage ? '#0d9488' : '#e2e8f0' ?>;
                                                        background:<?= $page === $documentCurrentPage ? '#0d9488' : '#ffffff' ?>;
                                                        color:<?= $page === $documentCurrentPage ? '#ffffff' : '#334155' ?>;
                                                    "
                                                    <?= $page === $documentCurrentPage ? 'aria-current="page"' : '' ?>
                                                >
                                                    <?= $page ?>
                                                </a>
                                            <?php endfor; ?>
                                            <?php if ($documentCurrentPage < $documentTotalPages): ?>
                                                <a
                                                    href="<?= esc($buildHistoryPageUrl($documentCurrentPage + 1)) ?>"
                                                    class="tender-primary-btn"
                                                    style="display:inline-flex;align-items:center;gap:5px;text-decoration:none;padding:5px 8px;font-size:11px;line-height:1.2;min-width:0;"
                                                >
                                                    Next
                                                    <i class="fas fa-chevron-right"></i>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                        <span class="tender-muted" style="font-size:12px;">
                                            <?= $documentPerPage ?> dokumen per halaman
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </details>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="tender-empty-state">
                        <h4>Belum Ada Dokumen Tender</h4>
                        <p>Silakan unggah dokumen PDF untuk memulai analisis tender.</p>
                    </div>
                <?php endif; ?>
            </section>


            <section class="tender-result-card">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin-bottom:18px;">
                    <div>
                        <h4 style="margin-bottom:5px;">Informasi Paket Tender</h4>
                        <p style="margin:0;">Identitas paket dari modul Procurement.</p>
                    </div>
                    <?php if (!empty($package)): ?>
                        <span class="tender-analysis-status">● Paket Terhubung</span>
                    <?php else: ?>
                        <span class="tender-analysis-status">● Belum Memilih Paket</span>
                    <?php endif; ?>
                </div>

                <?php if (!empty($package)): ?>
                    <div class="tender-info-grid">
                        <div class="tender-info-card">
                            <span>Nama Paket</span>
                            <strong><?= esc($normalizeDisplayText($package['package_name'] ?? null) ?: '-') ?></strong>
                        </div>
                        <div class="tender-info-card">
                            <span>Instansi / Satuan Kerja</span>
                            <strong><?= esc($normalizeDisplayText($package['agency_name'] ?? null) ?: '-') ?></strong>
                        </div>
                        <div class="tender-info-card">
                            <span>Tahun Anggaran</span>
                            <strong><?= esc($normalizeDisplayText($package['fiscal_year'] ?? null) ?: '-') ?></strong>
                        </div>
                        <div class="tender-info-card">
                            <span>Pagu Anggaran</span>
                            <strong>
                                <?php if (isset($package['ceiling_amount'])): ?>
                                    Rp <?= esc(number_format((float) $package['ceiling_amount'], 0, ',', '.')) ?>
                                <?php else: ?>
                                    Belum tersedia
                                <?php endif; ?>
                            </strong>
                        </div>
                        <div class="tender-info-card">
                            <span>HPS</span>
                            <strong>Belum tersedia</strong>
                        </div>
                        <div class="tender-info-card">
                            <span>Metode Pemilihan</span>
                            <strong><?= esc($normalizeDisplayText($package['selection_method'] ?? null) ?: '-') ?></strong>
                        </div>
                        <div class="tender-info-card">
                            <span>Provinsi</span>
                            <strong><?= esc($normalizeDisplayText($package['province'] ?? null) ?: '-') ?></strong>
                        </div>
                        <div class="tender-info-card">
                            <span>Status Pengadaan</span>
                            <strong><?= esc($normalizeDisplayText($package['procurement_status'] ?? null) ?: '-') ?></strong>
                        </div>
                    </div>
                    <p class="tender-muted">
                        ID Paket: <?= esc($package['id']) ?>
                        &nbsp; | &nbsp;
                        Sumber: <?= esc($normalizeDisplayText($package['source_systems'] ?? null) ?: '-') ?>
                        <?php if (!empty($package['rup_id'])): ?>
                            &nbsp; | &nbsp;
                            ID RUP: <?= esc($package['rup_id']) ?>
                        <?php endif; ?>
                    </p>
                <?php else: ?>
                    <div class="tender-empty-state">
                        <div class="tender-empty-icon">◇</div>
                        <h4>Belum Ada Paket Tender Terpilih</h4>
                        <p>Pilih paket pengadaan dari modul Procurement untuk menampilkan informasi tender di sini.</p>
                    </div>
                <?php endif; ?>
            </section>


            <section class="tender-result-card">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin-bottom:18px;">
                    <div>
                        <h4 style="margin-bottom:5px;">Hasil Identifikasi Dokumen Tender</h4>
                        <p style="margin:0;">Informasi yang berhasil diidentifikasi dari dokumen PDF.</p>
                    </div>
                    <?php if (!empty($document) && ($document['extraction_status'] ?? '') === 'success'): ?>
                        <span class="tender-status tender-status-ok">EKSTRAKSI BERHASIL</span>
                    <?php elseif (!empty($document) && ($document['extraction_status'] ?? '') === 'failed'): ?>
                        <span class="tender-status tender-status-danger">EKSTRAKSI GAGAL</span>
                    <?php else: ?>
                        <span class="tender-status tender-status-warning">BELUM ADA HASIL</span>
                    <?php endif; ?>
                </div>

                <?php if (!empty($document)): ?>
                    <p class="tender-muted">
                        Nama dokumen: <?= esc($document['original_name'] ?? '-') ?>
                        &nbsp; | &nbsp;
                        Jumlah halaman: <?= esc($document['page_count'] ?? '-') ?>
                    </p>

                    <?php
                        $addendumInformation = is_array($tenderInformation['informasi_addendum'] ?? null)
                            ? $tenderInformation['informasi_addendum'] : [];
                        $addendumChangePages = is_array($addendumInformation['halaman_semula_menjadi'] ?? null)
                            ? $addendumInformation['halaman_semula_menjadi'] : [];
                        $addendumScopePages = is_array($addendumInformation['halaman_perubahan_ruang_lingkup_teknis'] ?? null)
                            ? $addendumInformation['halaman_perubahan_ruang_lingkup_teknis'] : [];
                        $addendumKakPages = is_array($addendumInformation['halaman_rujukan_kak_spse'] ?? null)
                            ? $addendumInformation['halaman_rujukan_kak_spse'] : [];
                        $addendumChapterStatements = is_array($addendumInformation['pernyataan_perubahan_bab'] ?? null)
                            ? $addendumInformation['pernyataan_perubahan_bab'] : [];
                    ?>
                    <?php if (!empty($addendumInformation)): ?>
                        <div style="margin:12px 0 18px;padding:14px 16px;border:1px solid #bfdbfe;border-radius:10px;background:#eff6ff;">
                            <div style="font-weight:700;color:#1e3a8a;margin-bottom:6px;">Informasi Perubahan Addendum</div>
                            <p style="margin:0 0 10px;color:#1e40af;font-size:13px;">
                                <?= esc($addendumInformation['catatan'] ?? 'Perubahan Addendum dicatat sebagai informasi dokumen dan tidak otomatis menjadi persyaratan penyedia.') ?>
                            </p>
                            <div style="display:flex;flex-wrap:wrap;gap:8px;font-size:12px;color:#1e3a8a;">
                                <span style="padding:5px 8px;border-radius:6px;background:#dbeafe;">Halaman SEMULA/MENJADI: <?= esc(!empty($addendumChangePages) ? implode(', ', $addendumChangePages) : 'Tidak terdeteksi') ?></span>
                                <span style="padding:5px 8px;border-radius:6px;background:#dbeafe;">Ruang lingkup teknis: <?= esc(!empty($addendumScopePages) ? implode(', ', $addendumScopePages) : 'Tidak terdeteksi') ?></span>
                                <span style="padding:5px 8px;border-radius:6px;background:#dbeafe;">Rujukan KAK/SPSE: <?= esc(!empty($addendumKakPages) ? implode(', ', $addendumKakPages) : 'Tidak terdeteksi') ?></span>
                            </div>
                            <?php if (!empty($addendumChapterStatements)): ?>
                                <details style="margin-top:10px;">
                                    <summary style="cursor:pointer;color:#1e3a8a;font-size:12px;font-weight:700;">Pernyataan perubahan BAB yang terbaca (<?= count($addendumChapterStatements) ?>)</summary>
                                    <ul style="margin:7px 0 0;padding-left:20px;color:#334155;font-size:12px;">
                                        <?php foreach ($addendumChapterStatements as $chapterStatement): ?>
                                            <li>Halaman <?= (int) ($chapterStatement['halaman'] ?? 0) ?>: <?= esc($chapterStatement['teks'] ?? '') ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </details>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php
                        $pdfDiagnostics = is_array($tenderInformation['diagnostik_ekstraksi_pdf'] ?? null)
                            ? $tenderInformation['diagnostik_ekstraksi_pdf'] : [];
                        $requirementCoverage = is_array($tenderInformation['cakupan_ekstraksi'] ?? null)
                            ? $tenderInformation['cakupan_ekstraksi'] : [];
                        $requirementMetadata = is_array($tenderInformation['metadata'] ?? null)
                            ? $tenderInformation['metadata'] : [];
                        $lowTextPages = is_array($pdfDiagnostics['low_text_pages'] ?? null)
                            ? $pdfDiagnostics['low_text_pages'] : [];
                        $pdfEngines = is_array($pdfDiagnostics['engine'] ?? null)
                            ? $pdfDiagnostics['engine'] : [];
                        $pageQualityRows = is_array($pdfDiagnostics['page_quality'] ?? null)
                            ? $pdfDiagnostics['page_quality'] : [];
                    ?>
                    <?php if (!empty($pdfDiagnostics) || !empty($requirementCoverage)): ?>
                        <details style="margin:12px 0 18px;border:1px solid #dbe4ee;border-radius:10px;background:#f8fafc;overflow:hidden;">
                            <summary style="cursor:pointer;padding:12px 15px;color:#1e293b;font-weight:700;">
                                Diagnostik Pembacaan PDF dan Ekstraksi Persyaratan
                                <span style="display:block;margin-top:4px;color:#64748b;font-size:12px;font-weight:400;">
                                    Rincian mesin pembaca, kualitas teks per halaman, cakupan LDP/LDK, dan jumlah temuan.
                                </span>
                            </summary>
                            <div style="padding:12px 15px;border-top:1px solid #e2e8f0;display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;">
                                <div class="tender-info-card">
                                    <span>Kategori Dokumen</span>
                                    <strong><?= esc($requirementCoverage['kategori_dokumen'] ?? ($document['document_category'] ?? '-')) ?></strong>
                                </div>
                                <div class="tender-info-card">
                                    <span>Mesin Pembaca</span>
                                    <strong><?= esc(!empty($pdfEngines) ? implode(', ', $pdfEngines) : 'Tidak tercatat') ?></strong>
                                </div>
                                <div class="tender-info-card">
                                    <span>OCR</span>
                                    <strong><?= !empty($pdfDiagnostics['ocr_available']) ? 'Tersedia' : 'Tidak tersedia' ?></strong>
                                </div>
                                <div class="tender-info-card">
                                    <span>Halaman dengan Teks</span>
                                    <strong><?= (int) ($pdfDiagnostics['pages_with_text'] ?? 0) ?> / <?= (int) ($pdfDiagnostics['page_count'] ?? ($document['page_count'] ?? 0)) ?></strong>
                                </div>
                                <div class="tender-info-card">
                                    <span>Rata-rata Karakter / Halaman</span>
                                    <strong><?= (int) ($pdfDiagnostics['average_characters_per_page'] ?? 0) ?></strong>
                                </div>
                                <div class="tender-info-card">
                                    <span>Halaman Teks Minim</span>
                                    <strong><?= count($lowTextPages) ?></strong>
                                </div>
                                <div class="tender-info-card">
                                    <span>LDP</span>
                                    <strong><?= esc($requirementCoverage['status_ldp'] ?? 'Belum diperiksa') ?></strong>
                                </div>
                                <div class="tender-info-card">
                                    <span>LDK</span>
                                    <strong><?= esc($requirementCoverage['status_ldk'] ?? 'Belum diperiksa') ?></strong>
                                </div>
                                <div class="tender-info-card">
                                    <span>Temuan Administrasi</span>
                                    <strong><?= (int) ($requirementMetadata['total_administrasi'] ?? 0) ?></strong>
                                </div>
                                <div class="tender-info-card">
                                    <span>Temuan Kualifikasi</span>
                                    <strong><?= (int) ($requirementMetadata['total_kualifikasi'] ?? 0) ?></strong>
                                </div>
                                <div class="tender-info-card">
                                    <span>Temuan SBU</span>
                                    <strong><?= (int) ($requirementMetadata['total_sbu'] ?? 0) ?></strong>
                                </div>
                                <div class="tender-info-card">
                                    <span>Temuan Pengalaman</span>
                                    <strong><?= (int) ($requirementMetadata['total_pengalaman'] ?? 0) ?></strong>
                                </div>
                            </div>
                            <?php if (!empty($lowTextPages)): ?>
                                <p style="margin:0;padding:0 15px 10px;color:#92400e;font-size:12px;">
                                    Halaman yang perlu diperiksa: <?= esc(implode(', ', array_slice($lowTextPages, 0, 40))) ?><?= count($lowTextPages) > 40 ? ' dan lainnya' : '' ?>.
                                </p>
                            <?php endif; ?>
                            <?php if (!empty($pdfDiagnostics['ocr_note'])): ?>
                                <p style="margin:0;padding:0 15px 12px;color:#92400e;font-size:12px;">
                                    <?= esc($pdfDiagnostics['ocr_note']) ?>
                                </p>
                            <?php endif; ?>
                            <?php if (!empty($requirementCoverage['catatan'])): ?>
                                <p style="margin:0;padding:0 15px 12px;color:#475569;font-size:12px;">
                                    <?= esc($requirementCoverage['catatan']) ?>
                                </p>
                            <?php endif; ?>
                        </details>
                    <?php endif; ?>

                    <?php if (($document['extraction_status'] ?? '') === 'success' && !empty($tenderInformation)): ?>
                        <div class="tender-info-grid">
                            <div class="tender-info-card">
                                <span>Nama Pekerjaan</span>
                                <strong><?= esc($normalizeDisplayText($tenderInformation['nama_pekerjaan'] ?? null) ?: '-') ?></strong>
                            </div>
                            <div class="tender-info-card">
                                <span>Unit Kerja</span>
                                <strong><?= esc($normalizeDisplayText($tenderInformation['unit_kerja'] ?? null) ?: '-') ?></strong>
                            </div>
                            <div class="tender-info-card">
                                <span>Instansi</span>
                                <strong><?= esc($normalizeDisplayText($tenderInformation['instansi'] ?? null) ?: '-') ?></strong>
                            </div>
                            <div class="tender-info-card">
                                <span>Direktorat</span>
                                <strong><?= esc($normalizeDisplayText($tenderInformation['direktorat'] ?? null) ?: '-') ?></strong>
                            </div>
                            <div class="tender-info-card">
                                <span>Tahun Anggaran</span>
                                <strong><?= esc($normalizeDisplayText($tenderInformation['tahun_anggaran'] ?? null) ?: '-') ?></strong>
                            </div>
                            <div class="tender-info-card">
                                <span>Pagu Anggaran</span>
                                <strong><?= esc($normalizeDisplayText($tenderInformation['pagu'] ?? null) ?: '-') ?></strong>
                            </div>
                            <div class="tender-info-card">
                                <span>HPS</span>
                                <strong><?= esc($normalizeDisplayText($tenderInformation['hps'] ?? null) ?: '-') ?></strong>
                            </div>
                            <div class="tender-info-card">
                                <span>HPS Sebelum Pembulatan</span>
                                <strong><?= esc($normalizeDisplayText($tenderInformation['hps_sebelum_pembulatan'] ?? null) ?: '-') ?></strong>
                            </div>
                            <div class="tender-info-card">
                                <span>HPS Setelah Pembulatan</span>
                                <strong><?= esc($normalizeDisplayText($tenderInformation['hps_setelah_pembulatan'] ?? null) ?: ($normalizeDisplayText($tenderInformation['hps'] ?? null) ?: '-')) ?></strong>
                            </div>
                            <div class="tender-info-card">
                                <span>Sumber Pendanaan</span>
                                <strong><?= esc($normalizeDisplayText($tenderInformation['sumber_pendanaan'] ?? null) ?: '-') ?></strong>
                            </div>
                            <div class="tender-info-card">
                                <span>Jangka Waktu Pelaksanaan</span>
                                <strong><?= esc($normalizeDisplayText($tenderInformation['jangka_pelaksanaan'] ?? null) ?: '-') ?></strong>
                            </div>
                            <div class="tender-info-card">
                                <span>Masa Pemeliharaan</span>
                                <strong><?= esc($normalizeDisplayText($tenderInformation['masa_pemeliharaan'] ?? null) ?: '-') ?></strong>
                            </div>
                            <div class="tender-info-card">
                                <span>Desa</span>
                                <strong><?= esc($normalizeDisplayText($tenderInformation['lokasi']['desa'] ?? null) ?: '-') ?></strong>
                            </div>
                            <div class="tender-info-card">
                                <span>Kecamatan</span>
                                <strong><?= esc($normalizeDisplayText($tenderInformation['lokasi']['kecamatan'] ?? null) ?: '-') ?></strong>
                            </div>
                            <div class="tender-info-card">
                                <span>Kabupaten</span>
                                <strong><?= esc($normalizeDisplayText($tenderInformation['lokasi']['kabupaten'] ?? null) ?: '-') ?></strong>
                            </div>
                            <div class="tender-info-card">
                                <span>Provinsi</span>
                                <strong><?= esc($normalizeDisplayText($tenderInformation['lokasi']['provinsi'] ?? null) ?: '-') ?></strong>
                            </div>
                        </div>

                        <?php if (!empty($tenderInformation['sumber_informasi']) && is_array($tenderInformation['sumber_informasi'])): ?>
                            <details style="margin-top:10px;color:#64748b;font-size:11px;">
                                <summary style="cursor:pointer;color:#0d9488;font-weight:650;">Lihat halaman sumber informasi</summary>
                                <?php foreach ($tenderInformation['sumber_informasi'] as $sourceField => $sourceMeta): ?>
                                    <?php if (!is_array($sourceMeta) || empty($sourceMeta['halaman'])) continue; ?>
                                    <div style="margin-top:5px;"><?= esc(ucwords(str_replace('_', ' ', $sourceField))) ?>: halaman <?= esc(implode(', ', $sourceMeta['halaman'])) ?></div>
                                <?php endforeach; ?>
                            </details>
                        <?php endif; ?>

                        <?php if (!empty($tenderInformation['rincian_biaya']) && is_array($tenderInformation['rincian_biaya'])): ?>
                            <details class="scope-section-toggle" style="margin-top:18px;border:1px solid #e2e8f0;border-radius:10px;background:#fff;overflow:hidden;">
                                <summary style="cursor:pointer;list-style-position:inside;padding:14px 16px;background:#f8fafc;color:#1e293b;font-weight:700;">
                                    Rincian Biaya dan Kelompok Kegiatan
                                    <span style="display:block;margin:5px 0 0 20px;color:#64748b;font-size:12px;font-weight:400;">Rincian yang dikenali dari dokumen sumber; bukan persyaratan penyedia.</span>
                                </summary>
                                <div style="padding:14px 18px;">
                                    <?php foreach ($tenderInformation['rincian_biaya'] as $costGroup): ?>
                                        <?php if (!is_array($costGroup)) continue; ?>
                                        <div style="margin:0 0 12px;">
                                            <strong style="color:#1e293b;"><?= esc($costGroup['kode'] ?? '') ?>. <?= esc($costGroup['nama'] ?? '-') ?></strong>
                                            <?php if (!empty($costGroup['rincian'])): ?>
                                                <ul style="margin:6px 0 0 18px;color:#475569;font-size:12px;line-height:1.7;">
                                                    <?php foreach ($costGroup['rincian'] as $costDetail): ?><li><?= esc($costDetail) ?></li><?php endforeach; ?>
                                                </ul>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </details>
                        <?php endif; ?>

                        <details class="scope-section-toggle" style="margin-top:22px;border:1px solid #e2e8f0;border-radius:10px;background:#fff;overflow:hidden;">
                            <summary style="cursor:pointer;list-style-position:inside;padding:14px 16px;background:#f8fafc;color:#1e293b;font-weight:700;">
                                <span>Pembagian Lingkup Pekerjaan</span>
                                <span style="display:block;margin:5px 0 0 20px;color:#64748b;font-size:12px;font-weight:400;">Rincian lingkup pekerjaan ditampilkan berdasarkan hasil identifikasi dokumen.</span>
                            </summary>
                            <?php if (!empty($tenderInformation['lingkup_pekerjaan'])): ?>
                                <div class="scope-groups-grid">
                                    <?php foreach ($documentScopeGroups as $scopeGroup): ?>
                                        <section class="scope-group-card">
                                            <div class="scope-group-head">
                                                <div>
                                                    <h5><?= esc($scopeGroup['title']) ?></h5>
                                                    <p><?= esc($scopeGroup['subtitle']) ?></p>
                                                </div>
                                                <span class="scope-group-count"><?= count($scopeGroup['items']) ?> item</span>
                                            </div>
                                            <?php if (!empty($scopeGroup['items'])): ?>
                                                <ol class="scope-group-list">
                                                    <?php foreach ($scopeGroup['items'] as $scopeItem): ?>
                                                        <li><span><?= esc($scopeItem['nama']) ?></span></li>
                                                    <?php endforeach; ?>
                                                </ol>
                                            <?php else: ?>
                                                <div class="scope-empty">Belum ada rincian pekerjaan pada kelompok ini.</div>
                                            <?php endif; ?>
                                        </section>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p style="color:#7b8494;margin-bottom:0;">Tidak ditemukan dalam dokumen yang diunggah.</p>
                            <?php endif; ?>
                        </details>
                    <?php elseif (!empty($document['extraction_error'])): ?>
                        <div class="tender-empty-state">
                            <h4>Ekstraksi Dokumen Belum Berhasil</h4>
                            <p><?= esc($document['extraction_error']) ?></p>
                        </div>
                    <?php else: ?>
                        <div class="tender-empty-state">
                            <h4>Informasi Tender Belum Tersedia</h4>
                            <p>Dokumen belum menghasilkan data identifikasi yang dapat ditampilkan.</p>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="tender-empty-state">
                        <div class="tender-empty-icon">◇</div>
                        <h4>Belum Ada Dokumen Tender</h4>
                        <p>Unggah dokumen PDF untuk menampilkan hasil identifikasi informasi tender di sini.</p>
                    </div>
                <?php endif; ?>
            </section>

            <?php
            $mergedAnalysis = $mergedAnalysis ?? [];
            $mergedInformation = is_array($mergedAnalysis['informasi'] ?? null) ? $mergedAnalysis['informasi'] : [];
            $mergedLocation = is_array($mergedInformation['lokasi'] ?? null) ? $mergedInformation['lokasi'] : [];
            $mergedScope = is_array($mergedAnalysis['lingkup_pekerjaan'] ?? null) ? $mergedAnalysis['lingkup_pekerjaan'] : [];
            $mergedScopeGroups = $buildScopeGroups($mergedScope, $displayJobName);
            $mergedAdministrative = is_array($mergedAnalysis['persyaratan_administrasi'] ?? null) ? $mergedAnalysis['persyaratan_administrasi'] : [];
            $mergedQualification = is_array($mergedAnalysis['persyaratan_kualifikasi'] ?? null) ? $mergedAnalysis['persyaratan_kualifikasi'] : [];
            $mergedProblemDocuments = is_array($mergedAnalysis['dokumen_bermasalah'] ?? null) ? $mergedAnalysis['dokumen_bermasalah'] : [];
            $mergedInformationFields = [
                'nama_pekerjaan' => 'Nama Pekerjaan',
                'unit_kerja' => 'Unit Kerja',
                'instansi' => 'Instansi',
                'direktorat' => 'Direktorat',
                'tahun_anggaran' => 'Tahun Anggaran',
                'pagu' => 'Pagu Anggaran',
                'hps' => 'HPS',
                'hps_sebelum_pembulatan' => 'HPS Sebelum Pembulatan',
                'hps_setelah_pembulatan' => 'HPS Setelah Pembulatan',
                'sumber_pendanaan' => 'Sumber Pendanaan',
                'jangka_pelaksanaan' => 'Jangka Waktu Pelaksanaan',
                'masa_pemeliharaan' => 'Masa Pemeliharaan',
            ];
            $mergedLocationFields = [
                'desa' => 'Desa',
                'kecamatan' => 'Kecamatan',
                'kabupaten' => 'Kabupaten',
                'provinsi' => 'Provinsi',
            ];
            $mergedRequirementGroups = [
                'Persyaratan Administrasi' => $mergedAdministrative,
                'Persyaratan Kualifikasi' => $mergedQualification,
            ];
            $mergedPersonnelCount = is_array($mergedAnalysis['persyaratan_tenaga_ahli'] ?? null) ? count($mergedAnalysis['persyaratan_tenaga_ahli']) : 0;
            $mergedSbuCount = is_array($mergedAnalysis['persyaratan_sbu'] ?? null) ? count($mergedAnalysis['persyaratan_sbu']) : 0;
            $mergedExperienceCount = is_array($mergedAnalysis['persyaratan_pengalaman'] ?? null) ? count($mergedAnalysis['persyaratan_pengalaman']) : 0;
            $mergedTotalRequirements = count($mergedAdministrative) + count($mergedQualification) + $mergedPersonnelCount + $mergedSbuCount + $mergedExperienceCount;
            ?>

            <?php if ((int) ($packageId ?? 0) > 0 && count($scenarioList) > 1): ?>
                <section class="tender-result-card" style="border:1px solid #99f6e4;background:#f0fdfa;">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;">
                        <div>
                            <h4 style="margin:0 0 5px;color:#10243a;">Skenario Persyaratan Tender</h4>
                            <p style="margin:0;color:#475569;font-size:13px;">
                                Pilih skenario kualifikasi yang akan dianalisis. Persyaratan antar-skenario tidak dijumlahkan.
                            </p>
                        </div>

                        <form
                            method="get"
                            action="<?= site_url('tender-analysis') ?>"
                            style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;"
                        >
                            <input type="hidden" name="package_id" value="<?= (int) $packageId ?>">
                            <?php if (!empty($document['id'])): ?>
                                <input type="hidden" name="document_id" value="<?= (int) $document['id'] ?>">
                            <?php endif; ?>

                            <label for="tenderScenarioSelector" style="font-size:13px;font-weight:600;color:#334155;">
                                Skenario aktif
                            </label>
                            <select
                                id="tenderScenarioSelector"
                                name="skenario"
                                required
                                onchange="this.form.submit()"
                                style="min-width:230px;max-width:100%;padding:10px 12px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#10243a;"
                            >
                                <option value="">-- Pilih skenario --</option>
                                <?php foreach ($scenarioList as $scenarioOption): ?>
                                    <?php
                                        if (!is_array($scenarioOption)) {
                                            continue;
                                        }

                                        $optionId = $normalizeDisplayText(
                                            $scenarioOption['id'] ?? $scenarioOption['scenario_id'] ?? ''
                                        );

                                        $optionLabel = $normalizeDisplayText(
                                            $scenarioOption['label'] ?? $scenarioOption['nama'] ?? $optionId
                                        );
                                    ?>
                                    <?php if ($optionId !== ''): ?>
                                        <option
                                            value="<?= esc($optionId) ?>"
                                            <?= $optionId === $activeScenarioId ? 'selected' : '' ?>
                                        >
                                            <?= esc($optionLabel) ?>
                                        </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </div>

                    <?php if ($activeScenarioId === ''): ?>
                        <p style="margin:12px 0 0;color:#b45309;font-size:13px;">
                            Pilih salah satu skenario untuk menampilkan hasil analisis dan evaluasi kesiapan.
                        </p>
                    <?php elseif ($activeScenarioLabel !== ''): ?>
                        <p style="margin:12px 0 0;color:#0f766e;font-size:13px;">
                            Skenario yang sedang ditampilkan: <strong><?= esc($activeScenarioLabel) ?></strong>
                        </p>
                    <?php endif; ?>
                </section>
            <?php elseif ($activeScenarioLabel !== ''): ?>
                <div style="margin:0 0 15px;padding:10px 14px;background:#f0fdfa;border:1px solid #ccfbf1;border-radius:8px;color:#0f766e;font-size:13px;">
                    Skenario analisis: <strong><?= esc($activeScenarioLabel) ?></strong>
                </div>
            <?php endif; ?>

            <?php if (
                (int) ($packageId ?? 0) > 0
                && !empty($mergedAnalysis)
                && (count($scenarioList) <= 1 || $activeScenarioId !== '')
            ): ?>

            <section class="tender-result-card">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin-bottom:18px;">
                    <div>
                        <h4 style="margin-bottom:5px;">Analisis Gabungan Dokumen Tender</h4>
                        <p style="margin:0;">
                            Hasil penggabungan informasi dan persyaratan sesuai skenario
                            yang dipilih. Dokumen umum dapat digunakan bersama untuk
                            informasi proyek dan lingkup pekerjaan.
                        </p>
                    </div>
                    <span class="tender-status tender-status-ok">
                        STAGE 2 - PENGGABUNGAN
                    </span>
                </div>

                <!-- STATISTIK DOKUMEN -->

                <div class="tender-info-grid">
                    <div class="tender-info-card">
                        <span>Total Dokumen</span>
                        <strong>
                            <?= (int) ($mergedAnalysis['jumlah_dokumen'] ?? 0) ?>
                            Dokumen
                        </strong>
                    </div>
                    <div class="tender-info-card">
                        <span>Ekstraksi Berhasil</span>
                        <strong style="color:#15803d;">
                            <?= (int) ($mergedAnalysis['jumlah_dokumen_berhasil'] ?? 0) ?>
                            Dokumen
                        </strong>
                    </div>
                    <div class="tender-info-card">
                        <span>Dokumen Bermasalah</span>
                        <strong style="color:#b45309;">
                            <?= (int) ($mergedAnalysis['jumlah_dokumen_bermasalah'] ?? 0) ?>
                            Dokumen
                        </strong>
                    </div>
                    <div class="tender-info-card">
                        <span>Total Indikasi Persyaratan Gabungan</span>
                        <strong>
                            <?= $mergedTotalRequirements ?>
                            Persyaratan
                        </strong>
                    </div>
                </div>

                <!-- DOKUMEN BERMASALAH -->

                <?php if (!empty($mergedProblemDocuments)): ?>

                    <div style="margin-top:18px;padding:15px;background:#fff8e8;border:1px solid #f2dfb5;border-radius:10px;">

                        <strong style="color:#946200;">
                            Dokumen Memerlukan Pemeriksaan
                        </strong>

                        <?php foreach ($mergedProblemDocuments as $problem): ?>

                            <?php if (!is_array($problem)) continue; ?>

                            <div style="margin-top:9px;font-size:13px;color:#475569;">
                                <strong>
                                    <?= esc($problem['nama_dokumen'] ?? 'Dokumen tidak diketahui') ?>
                                </strong>

                                <?php if (!empty($problem['pesan'])): ?>
                                    <div><?= esc($problem['pesan']) ?></div>
                                <?php elseif (!empty($problem['error'])): ?>
                                    <div><?= esc($problem['error']) ?></div>
                                <?php endif; ?>
                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

                <!-- INFORMASI TENDER GABUNGAN -->

                <div style="margin-top:25px;">

                    <h4 style="margin-bottom:12px;">
                        Informasi Tender Gabungan
                    </h4>

                    <div class="tender-info-grid">

                        <?php foreach ($mergedInformationFields as $field => $label): ?>

                            <?php
                            $fieldData = $mergedInformation[$field] ?? [];
                            $fieldValue = is_array($fieldData)
                                ? ($fieldData['nilai'] ?? null)
                                : $fieldData;

                            $hasConflict = is_array($fieldData)
                                && !empty($fieldData['ada_konflik']);
                            ?>

                            <div class="tender-info-card">

                                <span><?= esc($label) ?></span>

                                <strong>
                                    <?= esc(
                                        ($fieldValue !== null && $fieldValue !== '')
                                            ? $normalizeDisplayText($fieldValue)
                                            : 'Belum ditemukan'
                                    ) ?>
                                </strong>

                                <?php if ($hasConflict): ?>
                                    <span class="badge badge-danger" style="margin-top:7px;">
                                        Terdapat Perbedaan Data
                                    </span>
                                <?php endif; ?>

                                <?php if (
                                    is_array($fieldData)
                                    && !empty($fieldData['nilai_ditemukan'])
                                ): ?>

                                    <?php if (!empty($fieldData['nilai_ditemukan'])): ?>

                                        <details style="margin-top:8px;">

                                            <summary style="cursor:pointer;color:#0d9488;font-size:12px;font-weight:600;">
                                                Lihat Seluruh Nilai dan Sumber
                                            </summary>

                                            <?php foreach ($fieldData['nilai_ditemukan'] as $variation): ?>

                                                <?php if (!is_array($variation)) continue; ?>

                                                <div style="margin-top:9px;font-size:12px;color:#475569;">

                                                    <strong>
                                                        <?= esc($normalizeDisplayText($variation['nilai'] ?? null) ?: '-') ?>
                                                    </strong>

                                                    <?php foreach (($variation['sumber'] ?? []) as $source): ?>

                                                        <?php if (!is_array($source)) continue; ?>

                                                        <div>
                                                            <?= esc($source['nama_dokumen'] ?? 'Dokumen Tender') ?>
                                                            <?php if (!empty($source['halaman'])): ?> · halaman <?= esc(implode(', ', $source['halaman'])) ?><?php endif; ?>
                                                        </div>

                                                    <?php endforeach; ?>

                                                </div>

                                            <?php endforeach; ?>

                                        </details>

                                    <?php endif; ?>

                                <?php endif; ?>

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <?php if (!empty($mergedInformation['rincian_biaya']) && is_array($mergedInformation['rincian_biaya'])): ?>
                        <details class="scope-section-toggle" style="margin-top:18px;border:1px solid #e2e8f0;border-radius:10px;background:#fff;overflow:hidden;">
                            <summary style="cursor:pointer;list-style-position:inside;padding:14px 16px;background:#f8fafc;color:#1e293b;font-weight:700;">
                                Rincian Biaya dan Kelompok Kegiatan Gabungan
                                <span style="display:block;margin:5px 0 0 20px;color:#64748b;font-size:12px;font-weight:400;">Informasi RAB/HPS yang digabung dari dokumen sumber, bukan persyaratan penyedia.</span>
                            </summary>
                            <div style="padding:14px 18px;">
                                <?php foreach ($mergedInformation['rincian_biaya'] as $costGroup): ?>
                                    <?php if (!is_array($costGroup)) continue; ?>
                                    <div style="margin:0 0 12px;">
                                        <strong style="color:#1e293b;"><?= esc($costGroup['kode'] ?? '') ?>. <?= esc($costGroup['nama'] ?? '-') ?></strong>
                                        <?php if (!empty($costGroup['rincian'])): ?>
                                            <ul style="margin:6px 0 0 18px;color:#475569;font-size:12px;line-height:1.7;">
                                                <?php foreach ($costGroup['rincian'] as $costDetail): ?><li><?= esc($costDetail) ?></li><?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>
                                        <?php foreach (($costGroup['sumber'] ?? []) as $costSource): ?>
                                            <div style="margin-top:5px;color:#64748b;font-size:11px;"><?= esc($costSource['nama_dokumen'] ?? 'Dokumen Tender') ?><?php if (!empty($costSource['halaman'])): ?> · halaman <?= esc(implode(', ', $costSource['halaman'])) ?><?php endif; ?></div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    <?php endif; ?>

                    <!-- LOKASI -->

                    <h4 style="margin:22px 0 12px;">
                        Lokasi Pekerjaan Gabungan
                    </h4>

                    <div class="tender-info-grid">

                        <?php foreach ($mergedLocationFields as $field => $label): ?>

                            <?php
                            $locationData = $mergedLocation[$field] ?? [];
                            $locationValue = is_array($locationData)
                                ? ($locationData['nilai'] ?? null)
                                : $locationData;

                            $locationConflict = is_array($locationData)
                                && !empty($locationData['ada_konflik']);
                            ?>

                            <div class="tender-info-card">

                                <span><?= esc($label) ?></span>

                                <strong>
                                    <?= esc(
                                        ($locationValue !== null && $locationValue !== '')
                                            ? $normalizeDisplayText($locationValue)
                                            : 'Belum ditemukan'
                                    ) ?>
                                </strong>

                                <?php if ($locationConflict): ?>
                                    <span class="badge badge-danger" style="margin-top:7px;">
                                        Terdapat Perbedaan Data
                                    </span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <!-- LINGKUP PEKERJAAN PER GEDUNG -->
                <details class="scope-section-toggle" style="margin-top:25px;border:1px solid #e2e8f0;border-radius:10px;background:#fff;overflow:hidden;">
                    <summary style="cursor:pointer;list-style-position:inside;padding:14px 16px;background:#f8fafc;color:#1e293b;font-weight:700;">
                        <span>Lingkup Pekerjaan Gabungan</span>
                        <span style="display:block;margin:5px 0 0 20px;color:#64748b;font-size:12px;font-weight:400;">
                            Rincian lingkup pekerjaan dari seluruh dokumen yang berhasil digabungkan.
                        </span>
                    </summary>
                    <?php if (!empty($mergedScope)): ?>
                        <div class="scope-groups-grid">
                            <?php foreach ($mergedScopeGroups as $scopeGroup): ?>
                                <section class="scope-group-card">
                                    <div class="scope-group-head">
                                        <div>
                                            <h5><?= esc($scopeGroup['title']) ?></h5>
                                            <p><?= esc($scopeGroup['subtitle']) ?></p>
                                        </div>
                                        <span class="scope-group-count"><?= count($scopeGroup['items']) ?> item</span>
                                    </div>
                                    <?php if (!empty($scopeGroup['items'])): ?>
                                        <ol class="scope-group-list">
                                            <?php foreach ($scopeGroup['items'] as $scopeItem): ?>
                                                <li>
                                                    <div>
                                                        <span><?= esc($scopeItem['nama']) ?></span>
                                                        <?php if (!empty($scopeItem['sumber'])): ?>
                                                            <details style="margin-top:5px;">
                                                                <summary style="cursor:pointer;color:#0d9488;font-size:11px;font-weight:650;">Lihat sumber dokumen</summary>
                                                                <?php foreach ($scopeItem['sumber'] as $source): ?>
                                                                    <?php if (!is_array($source)) continue; ?>
                                                                    <div style="font-size:11px;color:#64748b;margin-top:4px;">
                                                                        <?= esc($source['nama_dokumen'] ?? 'Dokumen Tender') ?>
                                                                    </div>
                                                                <?php endforeach; ?>
                                                            </details>
                                                        <?php endif; ?>
                                                    </div>
                                                </li>
                                            <?php endforeach; ?>
                                        </ol>
                                    <?php else: ?>
                                        <div class="scope-empty">Belum ada rincian pekerjaan pada kelompok ini.</div>
                                    <?php endif; ?>
                                </section>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="tender-muted">Belum ditemukan lingkup pekerjaan dari dokumen yang berhasil diekstrak.</p>
                    <?php endif; ?>
                </details>

            </section>

            <?php endif; ?>

            <?php
            /*
             * Gunakan hasil merge sebagai sumber utama tampilan.
             */
            $analysisForDisplay = is_array($mergedAnalysis) ? $mergedAnalysis : $tenderInformation;
            $administrativeRequirements = $analysisForDisplay['persyaratan_administrasi'] ?? [];
            $qualificationRequirements = $analysisForDisplay['persyaratan_kualifikasi'] ?? [];
            $sbuRequirements = $analysisForDisplay['persyaratan_sbu'] ?? [];
            $experienceRequirements = $analysisForDisplay['persyaratan_pengalaman'] ?? [];
            $administrativeRequirements = is_array($administrativeRequirements) ? $administrativeRequirements : [];
            $qualificationRequirements = is_array($qualificationRequirements) ? $qualificationRequirements : [];
            $sbuRequirements = is_array($sbuRequirements) ? $sbuRequirements : [];
            $experienceRequirements = is_array($experienceRequirements) ? $experienceRequirements : [];

            // Administrasi dan kualifikasi tetap diidentifikasi dan ditampilkan
            // sebagai hasil ekstraksi, tanpa mengembalikan tab lama.
            $renderExtractedRequirementGroup = static function (string $title, array $items) use ($normalizeDisplayText): string {
                ob_start();
                ?>
                <section class="tender-result-card" style="margin-top:14px;">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:12px;">
                        <h4 style="margin:0;color:#10243a;"><?= esc($title) ?></h4>
                        <span class="tender-status <?= !empty($items) ? 'tender-status-ok' : 'tender-status-warning' ?>"><?= count($items) ?> INDIKASI</span>
                    </div>
                    <?php if (!empty($items)): ?>
                        <div style="display:grid;gap:10px;">
                            <?php foreach ($items as $item): if (!is_array($item)) continue; ?>
                                <article style="padding:12px;border:1px solid #e2e8f0;border-radius:10px;background:#fff;">
                                    <strong style="display:block;color:#1e293b;font-size:13px;"><?= esc($normalizeDisplayText($item['nama'] ?? null) ?: 'Persyaratan teridentifikasi') ?></strong>
                                    <?php $detail = $normalizeDisplayText($item['ketentuan'] ?? $item['ringkasan'] ?? null); ?>
                                    <?php if ($detail !== ''): ?><p style="margin:6px 0 0;color:#475569;font-size:12px;line-height:1.6;"><?= esc($detail) ?></p><?php endif; ?>
                                    <?php $sources = is_array($item['sumber'] ?? null) ? $item['sumber'] : []; ?>
                                    <?php if (!empty($sources)): ?>
                                        <div style="margin-top:7px;color:#64748b;font-size:11px;">
                                            <?php foreach ($sources as $source): if (!is_array($source)) continue; ?>
                                                <span><?= esc($source['dokumen'] ?? $source['nama_dokumen'] ?? 'Dokumen tender') ?><?= !empty($source['halaman']) ? ' · halaman ' . (int) $source['halaman'] : '' ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p style="margin:0;color:#64748b;font-size:12px;">Belum ditemukan persyaratan pada kelompok ini di dokumen yang berhasil dibaca. Periksa dokumen sumber lain jika persyaratan tersebut berada di LDP/LDK atau dokumen pemilihan.</p>
                    <?php endif; ?>
                </section>
                <?php
                return (string) ob_get_clean();
            };
            ?>
            <?= $renderExtractedRequirementGroup('Persyaratan Administrasi', $administrativeRequirements) ?>
            <?= $renderExtractedRequirementGroup('Persyaratan Kualifikasi', $qualificationRequirements) ?>

            <?php
            // =====================================================
// KELOMPOK VARIASI KONFLIK PERSYARATAN SBU
// =====================================================

$sbuConflictGroups = [];

foreach ($sbuRequirements as $requirement) {
    if (empty($requirement['ada_konflik'])) {
        continue;
    }

    $requirementName = strtolower(
        trim($normalizeDisplayText($requirement['nama'] ?? null) ?: 'Persyaratan SBU')
    );

    $conflictKey = preg_replace(
        '/[^a-z0-9]/',
        '',
        $requirementName
    );

    if (!isset($sbuConflictGroups[$conflictKey])) {
        $sbuConflictGroups[$conflictKey] = [];
    }

    $sbuConflictGroups[$conflictKey][] = $requirement;
}

            $experienceRequirements = is_array($experienceRequirements) ? $experienceRequirements : [];

            /*
             * Buat indeks khusus untuk metadata sumber SBU dan pengalaman.
             * Nama persyaratan digunakan untuk mencocokkan baris tampilan.
             */
            $specialSourceRequirements = [];

            foreach (
                array_merge($sbuRequirements, $experienceRequirements)
                as $specialRequirement
            ) {
                if (!is_array($specialRequirement)) {
                    continue;
                }

                $specialName = mb_strtolower(
                    trim(
                        preg_replace(
                            '/\s+/',
                            ' ',
                            $normalizeDisplayText($specialRequirement['nama'] ?? null)
                        )
                    )
                );

                if ($specialName !== '') {
                    $specialSourceRequirements[$specialName] = $specialRequirement;
                }
            }

            /*
             * Gabungkan persyaratan administrasi dan kualifikasi.
             */
            $allRequirements = [];

            $requirementGroups = [
                'persyaratan_administrasi' => $administrativeRequirements,
                'persyaratan_kualifikasi'  => $qualificationRequirements,
            ];

            foreach ($requirementGroups as $category => $requirements) {
                foreach ($requirements as $index => $requirement) {
                    if (!is_array($requirement)) {
                        continue;
                    }

                    /*
                     * Untuk SBU dan pengalaman, gunakan metadata dari
                     * kategori khusus, bukan indeks kategori kualifikasi umum.
                     */
                    $requirementName = mb_strtolower(
                        trim(
                            preg_replace(
                                '/\s+/',
                                ' ',
                                $normalizeDisplayText($requirement['nama'] ?? null)
                            )
                        )
                    );

                    if (
                        $category === 'persyaratan_kualifikasi'
                        && isset($specialSourceRequirements[$requirementName])
                    ) {
                        $specialRequirement =
                            $specialSourceRequirements[$requirementName];

                        foreach ([
                            'sumber_gabungan',
                            'verifikasi_visual_per_sumber',
                            'status_visual',
                            'catatan_visual',
                            'sumber',
                        ] as $field) {
                            if (array_key_exists($field, $specialRequirement)) {
                                $requirement[$field] = $specialRequirement[$field];
                            }
                        }
                    }

                    $requirement['_verification_category'] = $category;
                    $requirement['_verification_index'] = $index;

                    $allRequirements[] = $requirement;
                }
            }

            /*
             * Checklist administrasi internal SIPRO tetap ditampilkan sebagai
             * daftar pemeriksaan profil perusahaan. Yang dihilangkan hanya
             * form verifikasi ulang jika dokumen profil sudah verified/active.
             */
            $adminChecklistItems = is_array($adminChecklistItems ?? null)
                ? $adminChecklistItems
                : [];

            foreach ($adminChecklistItems as $itemKey => $itemDefinition) {
                if (!is_array($itemDefinition)) {
                    continue;
                }

                $allRequirements[] = [
                    'nama' => $itemDefinition['nama'] ?? $itemKey,
                    'kategori' => 'Checklist Administrasi Internal',
                    'sifat' => $itemDefinition['sifat'] ?? 'Wajib',
                    'status' => 'Checklist Internal',
                    'ketentuan' => $itemDefinition['ketentuan'] ?? 'Periksa kelengkapan dokumen administrasi perusahaan.',
                    '_verification_category' => 'internal',
                    '_verification_index' => -1,
                    '_internal_checklist' => true,
                    '_internal_checklist_key' => (string) $itemKey,
                ];
            }

            $profileAdminDocsForChecklist = is_array($companyAdministrationDocuments ?? null) ? $companyAdministrationDocuments : [];

            $adminChecklistDocumentAliases = [
                'nib' => ['NIB'],
                'npwp' => ['NPWP'],
                'akta_perusahaan' => ['AKTA_PERUSAHAAN', 'AKTA_PENDIRIAN', 'AKTA_PERUBAHAN'],
                'pengesahan_ahu' => ['PENGESAHAN_AHU', 'AHU'],
                'dokumen_perpajakan' => ['STATUS_PAJAK', 'SKT', 'KSWP', 'NPWP'],
                'penandatangan_kuasa' => ['KEWENANGAN_TTD', 'SURAT_KUASA', 'DIREKTUR'],
                'pakta_integritas' => ['PAKTA_INTEGRITAS'],
                'administrasi_penawaran' => ['DOKUMEN_PENAWARAN', 'SURAT_PENAWARAN'],
                'jaminan_penawaran' => ['JAMINAN_PENAWARAN'],
            ];

            $documentId = (int) ($document['id'] ?? 0);
            $currentPackageId = $packageId ?? '';
            ?>


            <?php
            $analysisData = is_array($mergedAnalysis)
                ? $mergedAnalysis
                : $tenderInformation;

            $personnelRequirements = $analysisData['persyaratan_tenaga_ahli'] ?? [];
            $equipmentRequirements = $analysisData['persyaratan_peralatan'] ?? [];

            if (!is_array($personnelRequirements)) {
                $personnelRequirements = [];
            }

            if (!is_array($equipmentRequirements)) {
                $equipmentRequirements = [];
            }

            $personnelGroups = [];

            $normalizePersonnelGroup = static function ($value) use ($normalizeDisplayText): string {
                $value = mb_strtolower($normalizeDisplayText($value), 'UTF-8');
                if ($value === '') {
                    return '';
                }
                if (strpos($value, 'menengah') !== false || strpos($value, 'besar') !== false) {
                    return 'menengah_besar';
                }
                if (strpos($value, 'kecil') !== false) {
                    return 'kecil';
                }
                return '';
            };

            $selectedScenarioGroup = $normalizePersonnelGroup(
                $activeScenario['kelompok_kualifikasi']
                    ?? $analysisData['kualifikasi_peserta']['kelompok']
                    ?? ''
            );

            foreach ($personnelRequirements as $personnelIndex => $personnel) {
                if (!is_array($personnel)) {
                    continue;
                }

                $groupName = $normalizeDisplayText(
                    $personnel['kelompok_kualifikasi'] ?? $personnel['kualifikasi_usaha'] ?? null
                ) ?: 'Kelompok Tidak Diketahui';

                $personnelGroups[$groupName][] = [
                    'verification_index' => (int) $personnelIndex,
                    'data' => $personnel,
                ];
            }

            /*
             * Rekap status visual berdasarkan masing-masing sumber dokumen.
             */
            $buildVisualSummary = static function (array $requirements): array {
                $summary = [
                    'Aktif' => 0,
                    'Dicoret' => 0,
                    'Perlu Verifikasi Visual' => 0,
                ];

                foreach ($requirements as $requirement) {
                    if (!is_array($requirement)) {
                        continue;
                    }

                    $sources = $requirement['verifikasi_visual_per_sumber'] ?? [];

                    if (is_array($sources) && !empty($sources)) {
                        foreach ($sources as $source) {
                            if (!is_array($source)) {
                                continue;
                            }

                            $status = $source['status_visual']
                                ?? 'Perlu Verifikasi Visual';

                            if (!array_key_exists($status, $summary)) {
                                $status = 'Perlu Verifikasi Visual';
                            }

                            $summary[$status]++;
                        }

                        continue;
                    }

                    $status = $requirement['status_visual']
                        ?? 'Perlu Verifikasi Visual';

                    if (!array_key_exists($status, $summary)) {
                        $status = 'Perlu Verifikasi Visual';
                    }

                    $summary[$status]++;
                }

                return $summary;
            };

            $personnelVisualSummary = $buildVisualSummary(
                $personnelRequirements
            );

            ?>


            <?php
            $documentName = $normalizeDisplayText($document['original_name'] ?? null) ?: 'Dokumen Tender';

            $getSourceDocumentName = static function ($source) use ($documentName, $normalizeDisplayText): string {
                $sourceName = trim($normalizeDisplayText(
                    $source['nama_dokumen'] ?? $source['dokumen'] ?? null
                ));

                if (
                    $sourceName === ''
                    || in_array(strtolower($sourceName), ['dokumen', 'dokumen tender'], true)
                ) {
                    return $documentName;
                }

                return $sourceName;
            };
            ?>

            <?php
            log_message(
                'debug',
                'DEBUG VIEW EQUIPMENT COUNT: ' . (
                    isset($equipmentRequirements) && is_array($equipmentRequirements)
                        ? count($equipmentRequirements)
                        : -1
                )
            );
            ?>

            <section class="tender-result-card personnel-requirements-card">
                <div class="personnel-section-header">
                    <div class="personnel-section-title">
                        <h4>
                            <i class="fas fa-user-tie" style="color:#0d9488;margin-right:7px;"></i>
                            Persyaratan Tenaga Ahli
                        </h4>
                        <p>
                            Identifikasi kebutuhan personel berdasarkan kelompok kualifikasi
                            dan ketentuan dalam dokumen tender.
                        </p>
                    </div>
                    <div class="personnel-section-actions">
                        <span class="tender-status <?= !empty($personnelRequirements) ? 'tender-status-ok' : 'tender-status-warning' ?>">
                            <?= !empty($personnelRequirements)
                                ? count($personnelRequirements) . ' INDIKASI'
                                : 'BELUM TERSEDIA' ?>
                        </span>
                        <?php
                            $reprocessDocumentCategory = strtolower(trim((string) (
                                $document['document_category'] ?? 'other'
                            )));
                            $canReprocessDetails = in_array(
                                $reprocessDocumentCategory,
                                ['ldp', 'ldk', 'kak', 'technical', 'addendum', 'other'],
                                true
                            );
                        ?>
                        <?php if ($documentId > 0 && $canReprocessDetails): ?>
                            <form
                                id="reprocessPersonnelForm"
                                action="<?= site_url('tender-analysis/reprocess-details') ?>"
                                method="post"
                                class="reprocess-personnel-form"
                            >
                                <?= csrf_field() ?>
                                <input type="hidden" name="document_id" value="<?= esc($documentId) ?>">
                                <?php if ($activeScenarioId !== ''): ?>
                                    <input type="hidden" name="skenario" value="<?= esc($activeScenarioId) ?>">
                                <?php endif; ?>
                                <button type="submit" class="btn-reprocess-personnel">
                                    <i class="fas fa-sync-alt"></i>
                                    <span>Ekstraksi Ulang</span>
                                </button>
                            </form>
                        <?php elseif ($documentId > 0): ?>
                            <span class="tender-muted" style="font-size:12px;max-width:260px;">
                                Ekstraksi ulang detail tersedia untuk dokumen LDP, LDK, KAK, atau spesifikasi teknis.
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($personnelGroups)): ?>
                    <div class="personnel-group-note">
                        <i class="fas fa-info-circle"></i>
                        <div>
                            <strong>Catatan Kelompok Kualifikasi</strong>
                            <p>
                                Persyaratan dikelompokkan berdasarkan kualifikasi usaha
                                sebagaimana terbaca dalam dokumen. Kelompok Usaha Kecil
                                dan Usaha Menengah/Besar tidak otomatis dijumlahkan sebagai
                                kebutuhan personel yang harus dipenuhi secara bersamaan.
                            </p>
                        </div>
                    </div>

                    <?php foreach ($personnelGroups as $groupName => $personnelItems): ?>
                        <div class="personnel-group">
                            <div class="personnel-group-heading">
                                <strong>
                                    <i class="fas fa-layer-group"></i>
                                    <?= esc($groupName) ?>
                                </strong>
                                <span class="personnel-group-count">
                                    <?= count($personnelItems) ?> indikasi
                                </span>
                            </div>

                            <div class="personnel-table-wrapper">
                                <table class="personnel-requirements-table">
                                    <thead>
                                        <tr>
                                            <th style="width:50px;text-align:center;">No.</th>
                                            <th style="min-width:170px;">Jabatan</th>
                                            <th style="min-width:130px;">Status Penerapan</th>
                                            <th style="min-width:150px;">Pendidikan</th>
                                            <th style="width:100px;text-align:center;">Pengalaman</th>
                                            <th style="min-width:180px;">Sertifikat Kompetensi</th>
                                            <th style="width:115px;text-align:center;">Identifikasi</th>
                                            <th style="min-width:180px;">Sumber Dokumen</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($personnelItems as $personnelItem): ?>
                                            <?php
                                            $personnelIndex = $personnelItem['verification_index'];
                                            $personnel = $personnelItem['data'];
                                            $identificationStatus = $personnel['status_identifikasi'] ?? 'Perlu Verifikasi';
                                            $identificationClass = $identificationStatus === 'Ditemukan'
                                                ? 'badge-success'
                                                : 'badge-warning';

                                            $sources = $personnel['sumber'] ?? [];
                                            $sources = is_array($sources) ? $sources : [];
                                            $education = trim((string) ($personnel['pendidikan_minimal'] ?? ''));
                                            $experience = $personnel['pengalaman_tahun'] ?? null;
                                            $certificate = trim((string) ($personnel['sertifikat_kompetensi'] ?? ''));
                                            $skkNotRequired = ($personnel['skk_dipersyaratkan'] ?? null) === false;
                                            $applicationStatus = trim((string) ($personnel['status_penerapan'] ?? ''));
                                            $requirementGroup = $normalizePersonnelGroup(
                                                $personnel['kelompok_kualifikasi']
                                                    ?? $personnel['kualifikasi_usaha']
                                                    ?? ''
                                            );

                                            if (
                                                $selectedScenarioGroup !== ''
                                                && strpos(mb_strtolower($applicationStatus, 'UTF-8'), 'menunggu verifikasi kualifikasi paket') === 0
                                                && $requirementGroup !== ''
                                            ) {
                                                $applicationStatus = $requirementGroup === $selectedScenarioGroup
                                                    ? 'Berlaku pada skenario ' . $activeScenarioLabel
                                                    : 'Tidak berlaku pada skenario ' . $activeScenarioLabel;
                                            }
                                            ?>

                                            <tr>
                                                <td style="text-align:center;">
                                                    <?= esc($personnel['nomor'] ?? '-') ?>
                                                </td>
                                                <td>
                                                    <strong class="personnel-job-title">
                                                        <?= esc($personnel['jabatan'] ?? '-') ?>
                                                    </strong>
                                                </td>
                                                <td>
                                                    <?= $applicationStatus !== ''
                                                        ? esc($applicationStatus)
                                                        : '<span class="personnel-cell-muted">-</span>' ?>
                                                </td>
                                                <td>
                                                    <?= $education !== ''
                                                        ? esc($education)
                                                        : '<span class="personnel-cell-muted">-</span>' ?>
                                                </td>
                                                <td style="text-align:center;">
                                                    <?php if ($experience !== null && $experience !== ''): ?>
                                                        <span class="personnel-experience">
                                                            <?= esc($experience) ?> tahun
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="personnel-cell-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($skkNotRequired): ?>
                                                        <span class="personnel-cell-muted">SKK tidak dipersyaratkan</span>
                                                    <?php elseif ($certificate !== ''): ?>
                                                        <?= esc($certificate) ?>
                                                    <?php else: ?>
                                                        <span class="personnel-cell-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td style="text-align:center;">
                                                    <span class="badge <?= esc($identificationClass) ?>">
                                                        <?= esc($identificationStatus) ?>
                                                    </span>
                                                </td>

                                                <td style="min-width:180px;">
                                                    <?php
                                                    $combinedSources = $personnel['sumber_gabungan'] ?? [];
                                                    $combinedSources = is_array($combinedSources) ? $combinedSources : [];
                                                    ?>

                                                    <?php if (!empty($combinedSources)): ?>
                                                        <?php foreach ($combinedSources as $source): ?>
                                                            <?php
                                                            if (!is_array($source)) {
                                                                continue;
                                                            }

                                                            $sourceName = $getSourceDocumentName($source);
                                                            $sourcePages = $source['sumber'] ?? [];
                                                            ?>

                                                            <div class="personnel-source-item">
                                                                <span class="personnel-source-name">
                                                                    <?= esc($sourceName) ?>
                                                                </span>

                                                                <?php if (!empty($sourcePages) && is_array($sourcePages)): ?>
                                                                    <?php foreach ($sourcePages as $pageSource): ?>
                                                                        <?php if (!is_array($pageSource)) continue; ?>

                                                                        <span class="personnel-source-page">
                                                                            <i class="fas fa-file-pdf"></i>
                                                                            Halaman <?= esc($pageSource['halaman'] ?? '-') ?>
                                                                        </span>
                                                                    <?php endforeach; ?>
                                                                <?php else: ?>
                                                                    <span class="personnel-source-page">
                                                                        <i class="fas fa-file-pdf"></i>
                                                                        Halaman -
                                                                    </span>
                                                                <?php endif; ?>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    <?php else: ?>
                                                        <div class="personnel-source-item">
                                                            <span class="personnel-source-name">
                                                                <?= esc($documentName) ?>
                                                            </span>
                                                            <span class="personnel-source-page">
                                                                <i class="fas fa-file-pdf"></i>
                                                                Halaman -
                                                            </span>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="personnel-empty-state">
                        <i class="fas fa-user-tie"></i>
                        <h4>Data Tenaga Ahli Belum Tersedia</h4>
                        <p>
                            Belum ditemukan indikasi persyaratan tenaga ahli
                            dalam hasil ekstraksi dokumen ini.
                        </p>
                    </div>
                <?php endif; ?>

                <?php if (empty($personnelGroups) && !empty($personnelRecommendations) && is_array($personnelRecommendations)): ?>
                    <div class="personnel-sipro-recommendations" style="margin-top:18px;padding:16px;border:1px solid #cfe8e5;border-radius:10px;background:#f7fcfb;">
                        <div style="margin-bottom:12px;">
                            <h4 style="margin:0 0 4px;color:#134e4a;font-size:16px;">Saran Tenaga Ahli SIPRO</h4>
                            <p style="margin:0;color:#52616b;font-size:12px;line-height:1.5;">
                                Rekomendasi berdasarkan lingkup pekerjaan, <strong>bukan persyaratan wajib tender</strong>, dan tidak memengaruhi skor kesiapan.
                            </p>
                        </div>
                        <div class="personnel-table-wrapper" style="overflow-x:auto;">
                            <table class="personnel-requirements-table" style="min-width:820px;">
                                <thead>
                                    <tr>
                                        <th style="min-width:210px;">Posisi / Saran</th>
                                        <th style="min-width:155px;">Kandidat</th>
                                        <th style="min-width:155px;">Kecocokan Profil</th>
                                        <th style="min-width:125px;">SKK / Jenjang</th>
                                        <th style="min-width:145px;">Status Sertifikat</th>
                                        <th style="min-width:115px;">Masa Berlaku</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($personnelRecommendations as $recommendation): ?>
                                        <?php
                                        $recommendationCandidates = is_array($recommendation['candidates'] ?? null)
                                            ? $recommendation['candidates']
                                            : [];
                                        $recommendationPosition = $recommendation['position'] ?? '-';
                                        $recommendationQuantity = (int) ($recommendation['quantity'] ?? 1);
                                        $recommendationCompetency = $recommendation['competency'] ?? '';
                                        $candidateRowCount = max(1, count($recommendationCandidates));
                                        ?>
                                        <?php if ($recommendationCandidates): ?>
                                            <?php foreach ($recommendationCandidates as $candidateIndex => $candidate): ?>
                                                <tr>
                                                    <?php if ($candidateIndex === 0): ?>
                                                        <td rowspan="<?= $candidateRowCount ?>" style="vertical-align:top;background:#f1f8f7;">
                                                            <strong><?= esc($recommendationPosition) ?></strong>
                                                            <div style="margin-top:5px;font-size:11px;font-weight:600;color:#0f766e;">Saran: <?= $recommendationQuantity ?> orang</div>
                                                            <?php if ($recommendationCompetency !== ''): ?>
                                                                <div style="margin-top:7px;font-size:11px;color:#64748b;line-height:1.5;"><?= esc($recommendationCompetency) ?></div>
                                                            <?php endif; ?>
                                                        </td>
                                                    <?php endif; ?>
                                                    <td><strong><?= esc($candidate['name'] ?? 'Nama belum tersedia') ?></strong></td>
                                                    <td style="font-size:12px;"><?= esc($candidate['_recommendation_match'] ?? '-') ?></td>
                                                    <td style="font-size:12px;">
                                                        <?= !empty($candidate['skk_code']) ? 'SKK ' . esc($candidate['skk_code']) : '-' ?>
                                                        <?= !empty($candidate['level']) ? '<div style="margin-top:3px;">' . esc($candidate['level']) . '</div>' : '' ?>
                                                    </td>
                                                    <td style="font-size:12px;"><?= esc($candidate['_certificate_status'] ?? 'Status belum diketahui') ?></td>
                                                    <td style="font-size:12px;">
                                                        <?= !empty($candidate['valid_until'])
                                                            ? esc(date('d-m-Y', strtotime($candidate['valid_until'])))
                                                            : '-' ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td style="vertical-align:top;background:#f1f8f7;">
                                                    <strong><?= esc($recommendationPosition) ?></strong>
                                                    <div style="margin-top:5px;font-size:11px;font-weight:600;color:#0f766e;">Saran: <?= $recommendationQuantity ?> orang</div>
                                                    <?php if ($recommendationCompetency !== ''): ?>
                                                        <div style="margin-top:7px;font-size:11px;color:#64748b;line-height:1.5;"><?= esc($recommendationCompetency) ?></div>
                                                    <?php endif; ?>
                                                </td>
                                                <td colspan="5" style="font-size:12px;color:#9a3412;">Belum ada kandidat yang sesuai di profil perusahaan.</td>
                                            </tr>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p style="font-size:11px;color:#64748b;margin:10px 0 0;">
                            Pencocokan merupakan penyaringan awal. Periksa kembali kompetensi, sertifikat, masa berlaku, dan pengalaman sebelum penugasan.
                        </p>
                    </div>
                <?php endif; ?>
            </section>




            <?php $aiSuggestions = is_array($aiSuggestions ?? null) ? $aiSuggestions : []; ?>



            <?php if (!empty($analysisGenerated)): ?>
            <?php
            $hasReadinessEvaluation = is_array($readinessEvaluation ?? null);

            $readinessSummary = $hasReadinessEvaluation
                ? ($readinessEvaluation['summary'] ?? [])
                : [];

            $readinessStatus = $hasReadinessEvaluation
                ? ($readinessEvaluation['status'] ?? 'Belum Lengkap')
                : 'Belum Dianalisis';

            $readinessScore = $hasReadinessEvaluation
                ? ($readinessEvaluation['score'] ?? null)
                : null;

            $readinessLabel = $hasReadinessEvaluation
                ? ($readinessEvaluation['score_label'] ?? 'Evaluasi belum lengkap')
                : 'Ringkasan eksekutif belum tersedia';

            $totalRequirements = $readinessSummary['total_requirements'] ?? null;
            $fulfilledRequirements = $readinessSummary['fulfilled'] ?? null;
            $verificationRequirements = $readinessSummary['need_verification'] ?? null;
            $unfulfilledRequirements = $readinessSummary['not_fulfilled'] ?? null;
            ?>

            <section class="tender-result-card">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin-bottom:15px;">
                    <div>
                        <h4 style="margin-bottom:5px;">Ringkasan Eksekutif</h4>
                        <p style="margin:0;">
                            Ringkasan hasil pemeriksaan persyaratan tender dan kesiapan perusahaan.
                        </p>
                    </div>

                    <span class="tender-status tender-status-warning">
                        <?= esc(strtoupper($readinessStatus)); ?>
                    </span>
                </div>

                <?php if ($hasReadinessEvaluation): ?>

                    <div class="tender-info-grid">
                        <div class="tender-info-card">
                            <span>Skor Kesiapan</span>
                            <strong>
                                <?= $readinessScore !== null
                                    ? esc(number_format((float) $readinessScore, 2, ',', '.') . '%')
                                    : 'Belum dapat ditetapkan'; ?>
                            </strong>
                            <small><?= esc($readinessLabel); ?></small>
                        </div>

                        <div class="tender-info-card">
                            <span>Total Persyaratan</span>
                            <strong>
                                <?= $totalRequirements !== null
                                    ? esc(number_format((int) $totalRequirements, 0, ',', '.'))
                                    : 'Belum dihitung'; ?>
                            </strong>
                        </div>

                        <div class="tender-info-card">
                            <span>Persyaratan Terpenuhi</span>
                            <strong>
                                <?= $fulfilledRequirements !== null
                                    ? esc(number_format((int) $fulfilledRequirements, 0, ',', '.'))
                                    : 'Belum dievaluasi'; ?>
                            </strong>
                        </div>

                        <div class="tender-info-card">
                            <span>Perlu Verifikasi</span>
                            <strong>
                                <?= $verificationRequirements !== null
                                    ? esc(number_format((int) $verificationRequirements, 0, ',', '.'))
                                    : 'Belum dievaluasi'; ?>
                            </strong>
                        </div>

                        <div class="tender-info-card">
                            <span>Belum Terpenuhi</span>
                            <strong>
                                <?= $unfulfilledRequirements !== null
                                    ? esc(number_format((int) $unfulfilledRequirements, 0, ',', '.'))
                                    : 'Belum dievaluasi'; ?>
                            </strong>
                        </div>
                    </div>

                    <p class="tender-muted" style="margin-top:12px;">
                        Status dan jumlah persyaratan merupakan hasil evaluasi berdasarkan
                        data tender serta profil perusahaan yang tersedia. Skor kesiapan
                        hanya ditetapkan apabila seluruh komponen penilaian berbobot
                        dapat dievaluasi secara memadai.
                    </p>

                <?php else: ?>
                                    <span style="color:#991b1b;">Tidak ditemukan di Profil Perusahaan</span>
                                <?php endif; ?>
                            </td>
                            <td style="padding:9px;"><?= esc($formatDate($companySbu['valid_until'] ?? '')); ?></td>
                            <td style="padding:9px;"><span style="display:inline-block;padding:4px 7px;border-radius:20px;font-size:9px;font-weight:850;<?= esc($statusClass($itemStatus)); ?>"><?= esc(strtoupper($itemStatus)); ?></span><div style="margin-top:5px;color:#64748b;line-height:1.5;"><?= esc($item['reason'] ?? ''); ?></div></td>
                        </tr>
                        <?php $sourceLabel = $sourceText($item['sources'] ?? []); ?>
                        <?php if ($sourceLabel !== ''): ?><tr style="background:#fafcff;"><td colspan="5" style="padding:6px 9px;color:#64748b;font-size:10px;">Sumber persyaratan: <?= esc($sourceLabel); ?></td></tr><?php endif; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div style="padding:12px;border:1px dashed #cbd5e1;border-radius:9px;color:#64748b;font-size:11px;">Belum ada persyaratan SBU resmi yang berhasil diekstrak dan dapat dibandingkan dengan Profil Perusahaan.</div>
        <?php endif; ?>
    </div>

    <div style="margin-top:18px;">
        <h6 style="margin:0 0 9px;color:#173b63;font-size:13px;font-weight:850;">2. Pencocokan Tenaga Ahli Tender dengan Profil Perusahaan</h6>
        <?php if ($personnelItems !== []): ?>
            <div style="overflow-x:auto;">
                <table style="width:100%;min-width:900px;border-collapse:collapse;font-size:11px;">
                    <thead><tr style="background:#f1f5f9;color:#334155;">
                        <th style="padding:9px;text-align:left;">Posisi / Persyaratan Tender</th>
                        <th style="padding:9px;text-align:left;">SKK / Jenjang Diminta</th>
                        <th style="padding:9px;text-align:left;">Tenaga Ahli di Profil</th>
                        <th style="padding:9px;text-align:left;">SKK / Jenjang Profil</th>
                        <th style="padding:9px;text-align:left;">Pengalaman</th>
                        <th style="padding:9px;text-align:left;">Hasil</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($personnelItems as $item): ?>
                        <?php
                            $expert = is_array($item['company_expert'] ?? null) ? $item['company_expert'] : [];
                            $itemStatus = (string) ($item['status'] ?? 'Perlu Verifikasi');
                            $requiredSkk = trim((string) ($item['required_skk_code'] ?? ''));
                            $requiredSkkName = trim((string) ($item['required_skk_name'] ?? ''));
                            $requiredLevel = trim((string) ($item['required_level'] ?? ''));
                            $requiredExperience = $item['required_experience_years'] ?? null;
                            $verifiedExperience = $item['verified_experience_years'] ?? null;
                        ?>
                        <tr style="border-bottom:1px solid #e2e8f0;vertical-align:top;">
                            <td style="padding:9px;"><strong><?= esc($item['name'] ?? 'Posisi tenaga ahli'); ?></strong></td>
                            <td style="padding:9px;">
                                <?= esc($requiredSkk !== '' ? $requiredSkk : ($requiredSkkName !== '' ? $requiredSkkName : 'Tidak disebutkan')); ?>
                                <?php if ($requiredLevel !== ''): ?><div style="margin-top:3px;color:#64748b;">Jenjang <?= esc($requiredLevel); ?></div><?php endif; ?>
                            </td>
                            <td style="padding:9px;">
                                <?php if ($expert !== []): ?>
                                    <strong><?= esc($expert['name'] ?? 'Nama belum tersedia'); ?></strong>
                                    <div style="margin-top:3px;color:#64748b;"><?= esc($expert['position'] ?? ''); ?></div>
                                <?php else: ?>
                                    <span style="color:#991b1b;">Belum ditemukan kandidat sesuai</span>
                                <?php endif; ?>
                            </td>
                            <td style="padding:9px;">
                                <?= esc($expert['skk_code'] ?? '-'); ?>
                                <?php if (!empty($expert['skk_name'])): ?><div style="margin-top:3px;color:#64748b;"><?= esc($expert['skk_name']); ?></div><?php endif; ?>
                                <div style="margin-top:3px;color:#64748b;">Jenjang <?= esc($expert['level'] ?? '-'); ?></div>
                                <?php if (!empty($expert['valid_until'])): ?><div style="margin-top:3px;color:#64748b;">Berlaku s.d. <?= esc($formatDate($expert['valid_until'])); ?></div><?php endif; ?>
                            </td>
                            <td style="padding:9px;">
                                <?= $verifiedExperience !== null ? esc(number_format((float) $verifiedExperience, 1, ',', '.') . ' tahun terverifikasi') : 'Belum terverifikasi'; ?>
                                <?php if ($requiredExperience !== null && $requiredExperience !== ''): ?><div style="margin-top:3px;color:#64748b;">Minimum <?= esc((string) $requiredExperience); ?> tahun</div><?php endif; ?>
                            </td>
                            <td style="padding:9px;"><span style="display:inline-block;padding:4px 7px;border-radius:20px;font-size:9px;font-weight:850;<?= esc($statusClass($itemStatus)); ?>"><?= esc(strtoupper($itemStatus)); ?></span><div style="margin-top:5px;color:#64748b;line-height:1.5;"><?= esc($item['reason'] ?? ''); ?></div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div style="padding:12px;border:1px dashed #cbd5e1;border-radius:9px;color:#64748b;font-size:11px;">Belum ada persyaratan tenaga ahli resmi yang berhasil diekstrak dan dapat dibandingkan dengan Profil Perusahaan. Rekomendasi tenaga ahli SIPRO tidak dihitung sebagai persyaratan tender.</div>
        <?php endif; ?>
    </div>
</section>

                <?php else: ?>

                    <div class="tender-empty-state">
                        <h4>Ringkasan Eksekutif Belum Tersedia</h4>
                        <p>
                            Ringkasan eksekutif akan dibuat setelah persyaratan tender
                            berhasil diidentifikasi dan data profil perusahaan tersedia
                            untuk proses evaluasi.
                        </p>
                    </div>

                    <div class="tender-info-grid" style="margin-top:15px;">
                        <div class="tender-info-card">
                            <span>Total Persyaratan</span>
                            <strong>Belum dihitung</strong>
                        </div>

                        <div class="tender-info-card">
                            <span>Persyaratan Terpenuhi</span>
                            <strong>Belum dievaluasi</strong>
                        </div>

                        <div class="tender-info-card">
                            <span>Perlu Verifikasi</span>
                            <strong>Belum dievaluasi</strong>
                        </div>

                        <div class="tender-info-card">
                            <span>Belum Terpenuhi</span>
                            <strong>Belum dievaluasi</strong>
                        </div>
                    </div>

                    <p class="tender-muted" style="margin-top:12px;">
                        Penilaian pemenuhan persyaratan tidak dilakukan sebelum tersedia
                        data persyaratan tender dan profil perusahaan yang relevan.
                    </p>

                <?php endif; ?>
            </section>


            <?php
                $personnelItems = [];
                if (is_array($readinessEvaluation ?? null)) {
                    $personnelItems = $readinessEvaluation['components']['personnel']['items'] ?? [];
                }
                $hasPersonnelItems = is_array($personnelItems) && !empty($personnelItems);
            ?>

            <section class="tender-section-title">
                <div>
                    <h3>Hasil Analisis</h3>
                    <p>
                        Kesimpulan evaluasi kesiapan perusahaan berdasarkan
                        persyaratan tender dan data perusahaan.
                    </p>
                </div>

                <?php
                    $resultStatus = strtoupper(trim((string) (
                        $readinessEvaluation['status'] ?? 'Belum Dianalisis'
                    )));

                    $resultStatusClass = 'tender-status-warning';

                    if ($resultStatus === 'SIAP') {
                        $resultStatusClass = 'tender-status-success';
                    } elseif (
                        in_array($resultStatus, ['TIDAK SIAP', 'BELUM MEMENUHI'], true)
                    ) {
                        $resultStatusClass = 'tender-status-danger';
                    }
                ?>

                <span class="tender-status <?= esc($resultStatusClass); ?>">
                    <?= esc($resultStatus); ?>
                </span>
            </section>


            <?php
                $personnelItems = [];

                if (is_array($readinessEvaluation ?? null)) {
                    $personnelItems =
                        $readinessEvaluation['components']['personnel']['items'] ?? [];
                }

                $hasPersonnelItems = is_array($personnelItems)
                    && !empty($personnelItems);
            ?>

            <?php
                $readiness = is_array($readinessEvaluation ?? null) ? $readinessEvaluation : null;
                $readinessSummary = is_array($readiness['summary'] ?? null) ? $readiness['summary'] : [];
                $readinessComponents = is_array($readiness['components'] ?? null) ? $readiness['components'] : [];
                $readinessEvaluations = is_array($readiness['evaluations'] ?? null) ? $readiness['evaluations'] : [];
                $readinessStatus = $readiness['status'] ?? 'Belum Lengkap';
                $readinessStatusClass = 'verification';

                if (in_array($readinessStatus, [
                    'Sangat Siap',
                    'Cukup Siap',
                ], true)) {
                    $readinessStatusClass = 'fulfilled';
                } elseif (in_array($readinessStatus, [
                    'Perlu Peningkatan',
                    'Belum Siap',
                ], true)) {
                    $readinessStatusClass = 'unfulfilled';
                }

                $readinessScore = $readiness['score'] ?? null;

                $componentDefinitions = [
                    'sbu' => [
                        'label' => 'Kualifikasi SBU',
                        'description' => 'Kesesuaian klasifikasi dan kualifikasi badan usaha.',
                    ],
                    'experience' => [
                        'label' => 'Pengalaman Perusahaan',
                        'description' => 'Kesesuaian pengalaman pekerjaan perusahaan.',
                    ],
                    // Tenaga Ahli ditampilkan pada panel khusus Evaluasi Tenaga Ahli
                    // di atas, bukan sebagai rincian komponen kesiapan kedua.
                    'location' => [
                        'label' => 'Lokasi Perusahaan',
                        'description' => 'Faktor preferensi lokasi perusahaan terhadap paket tender.',
                    ],
                ];

                $additionalDefinitions = [
                    'administration' => [
                        'label' => 'Persyaratan Administrasi',
                        'description' => 'Pemeriksaan persyaratan administrasi tender.',
                    ],
                ];

                $getReadinessStatusClass = static function ($status) {
                    if ($status === 'Terpenuhi') {
                        return 'fulfilled';
                    }

                    if (
                        $status === 'Ada Kekurangan'
                        || $status === 'Tidak Terpenuhi'
                    ) {
                        return 'unfulfilled';
                    }

                    if ($status === 'Belum Dapat Dinilai') {
                        return 'not-assessed';
                    }

                    return 'verification';
                };

                // Gunakan skor dari kalkulator bersama. Money Finder membaca
                // field yang sama dari snapshot Generate sehingga nilainya identik.
                $sharedMeasuredFulfillment = is_array($measuredFulfillment ?? null)
                    ? $measuredFulfillment
                    : ['score' => null, 'component_count' => 0, 'components' => []];
                $readinessMeasuredComponents = is_array($sharedMeasuredFulfillment['components'] ?? null)
                    ? $sharedMeasuredFulfillment['components']
                    : [];
                $readinessMeasuredPercentage = isset($sharedMeasuredFulfillment['score'])
                    && is_numeric($sharedMeasuredFulfillment['score'])
                    ? (float) $sharedMeasuredFulfillment['score']
                    : null;
                $personnelRecommendationTotal = (int) ($sharedMeasuredFulfillment['personnel_recommendation_total'] ?? 0);
                $personnelRecommendationFulfilled = (int) ($sharedMeasuredFulfillment['personnel_recommendation_fulfilled'] ?? 0);
                $equipmentRecommendationTotal = (int) ($sharedMeasuredFulfillment['equipment_recommendation_total'] ?? 0);
                $equipmentRecommendationFulfilled = (int) ($sharedMeasuredFulfillment['equipment_recommendation_fulfilled'] ?? 0);
                $equipmentMeasuredPercentage = $sharedMeasuredFulfillment['equipment_percentage'] ?? null;

                $readinessAdvice = [];
                $readinessNotFulfilledForAdvice = max(0, (int) ($readinessSummary['not_fulfilled'] ?? 0));
                $readinessVerificationForAdvice = max(0, (int) ($readinessSummary['need_verification'] ?? 0));

                if ($readinessNotFulfilledForAdvice > 0) {
                    $readinessAdvice[] = 'Prioritaskan pemenuhan ' . $readinessNotFulfilledForAdvice
                        . ' persyaratan resmi yang belum terpenuhi. Perbarui data atau dokumen Profil Perusahaan yang relevan, lalu jalankan evaluasi kembali.';
                }

                if ($readinessVerificationForAdvice > 0) {
                    $readinessAdvice[] = 'Selesaikan verifikasi terhadap ' . $readinessVerificationForAdvice
                        . ' persyaratan resmi. Pastikan bukti, masa berlaku, klasifikasi, dan data pendukung sesuai dokumen tender.';
                }

                if ($readinessScore === null) {
                    $readinessAdvice[] = 'Skor kesiapan keseluruhan belum dapat ditetapkan. Lengkapi pemeriksaan persyaratan tender dan jangan menyimpulkan kesiapan final hanya dari persentase komponen yang sudah terukur.';
                }

                $personnelRecommendationMissingLabels = [];
                foreach (($personnelRecommendations ?? []) as $personnelRecommendationAdvice) {
                    if (empty($personnelRecommendationAdvice['candidates'])) {
                        $personnelRecommendationMissingLabels[] = trim((string) (
                            $personnelRecommendationAdvice['position'] ?? 'Posisi tenaga ahli'
                        ));
                    }
                }
                $personnelRecommendationMissing = count($personnelRecommendationMissingLabels);
                if ($personnelRecommendationMissing > 0) {
                    $readinessAdvice[] = 'Lengkapi Profil Tenaga Ahli untuk posisi rekomendasi SIPRO berikut: '
                        . implode(', ', $personnelRecommendationMissingLabels)
                        . '. Rekomendasi ini indikatif, bukan persyaratan wajib tender.';
                }

                // Rekomendasi KSO hanya dipicu oleh kekurangan pada persyaratan
                // inti yang secara wajar dapat ditutup melalui kontribusi anggota
                // KSO: SBU, pengalaman perusahaan, atau tenaga ahli.
                // Kekurangan administrasi, lokasi, serta rekomendasi peralatan
                // indikatif tidak otomatis menjadi alasan untuk membentuk KSO.
                $ksoCoreComponents = [
                    'SBU' => $readinessComponents['sbu'] ?? [],
                    'Pengalaman perusahaan' => $readinessComponents['experience'] ?? [],
                    'Tenaga ahli' => $readinessComponents['personnel'] ?? [],
                ];
                $ksoCoreEvaluatedCount = 0;
                $ksoCoreNotFulfilled = 0;
                $ksoCoreVerification = 0;
                $ksoCorePendingApplication = 0;
                $ksoCoreUnassessedCount = 0;
                $ksoCoreGapDetails = [];
                $ksoCoreVerificationDetails = [];
                $ksoCoreUnassessedDetails = [];

                foreach ($ksoCoreComponents as $ksoCoreLabel => $ksoCoreComponent) {
                    if (!is_array($ksoCoreComponent)) {
                        continue;
                    }

                    $ksoCoreTotal = max(0, (int) ($ksoCoreComponent['total'] ?? 0));
                    $ksoCoreMissing = max(0, (int) ($ksoCoreComponent['not_fulfilled'] ?? 0));
                    $ksoCoreNeedVerification = max(0, (int) ($ksoCoreComponent['need_verification'] ?? 0));
                    $ksoCorePending = max(0, (int) ($ksoCoreComponent['pending_application'] ?? 0));

                    $ksoCoreEvaluatedCount += $ksoCoreTotal;
                    $ksoCoreNotFulfilled += $ksoCoreMissing;
                    $ksoCoreVerification += $ksoCoreNeedVerification;
                    $ksoCorePendingApplication += $ksoCorePending;

                    if ($ksoCoreTotal === 0 && $ksoCorePending === 0) {
                        $ksoCoreUnassessedCount++;
                        $ksoCoreUnassessedDetails[] = $ksoCoreLabel;
                    }

                    if ($ksoCoreMissing > 0) {
                        $ksoCoreGapDetails[] = $ksoCoreLabel . ': ' . $ksoCoreMissing . ' persyaratan belum terpenuhi';
                    }
                    if ($ksoCoreNeedVerification > 0) {
                        $ksoCoreVerificationDetails[] = $ksoCoreLabel . ': ' . $ksoCoreNeedVerification . ' perlu verifikasi';
                    }
                }

                if ($ksoCoreNotFulfilled > 0) {
                    $ksoRecommendationStatus = 'DISARANKAN KSO';
                    $ksoRecommendationStatusColor = '#9a3412';
                    $ksoRecommendationStatusBackground = '#ffedd5';
                    $ksoRecommendationMessage = 'Ditemukan kekurangan pada persyaratan inti: '
                        . implode('; ', $ksoCoreGapDetails)
                        . '. Pertimbangkan KSO dengan mitra yang benar-benar memiliki SBU, pengalaman, atau tenaga ahli yang dibutuhkan. Pastikan bentuk kerja sama dan kontribusi mitra diperbolehkan oleh dokumen pemilihan.';
                } elseif ($ksoCoreVerification > 0 || $ksoCorePendingApplication > 0) {
                    $ksoRecommendationStatus = 'BELUM DAPAT DIPASTIKAN';
                    $ksoRecommendationStatusColor = '#92400e';
                    $ksoRecommendationStatusBackground = '#fef3c7';
                    $ksoRecommendationMessage = 'Masih ada persyaratan inti yang menunggu verifikasi atau keputusan penerapan'
                        . (!empty($ksoCoreVerificationDetails) ? ': ' . implode('; ', $ksoCoreVerificationDetails) : '')
                        . '. Selesaikan pemeriksaan tersebut terlebih dahulu sebelum memutuskan perlu tidaknya KSO.';
                } elseif ($ksoCoreUnassessedCount > 0) {
                    $ksoRecommendationStatus = 'BELUM DAPAT DIPASTIKAN';
                    $ksoRecommendationStatusColor = '#92400e';
                    $ksoRecommendationStatusBackground = '#fef3c7';
                    $ksoRecommendationMessage = 'Belum ada data persyaratan tender resmi yang cukup untuk menilai komponen inti: '
                        . implode(', ', $ksoCoreUnassessedDetails)
                        . '. Karena itu, SIPRO belum dapat menyimpulkan bahwa perusahaan tidak memerlukan KSO.';
                } elseif ($ksoCoreEvaluatedCount > 0) {
                    $ksoRecommendationStatus = 'BELUM PERLU KSO';
                    $ksoRecommendationStatusColor = '#166534';
                    $ksoRecommendationStatusBackground = '#dcfce7';
                    $ksoRecommendationMessage = 'Berdasarkan persyaratan inti SBU, pengalaman, dan tenaga ahli yang berhasil dievaluasi, belum ditemukan kekurangan yang mengharuskan dukungan mitra KSO. Kekurangan pada rekomendasi SIPRO yang bersifat indikatif sebaiknya ditinjau dan dipenuhi terlebih dahulu secara langsung bila memungkinkan.';
                } else {
                    $ksoRecommendationStatus = 'BELUM DAPAT DIPASTIKAN';
                    $ksoRecommendationStatusColor = '#92400e';
                    $ksoRecommendationStatusBackground = '#fef3c7';
                    $ksoRecommendationMessage = 'Data persyaratan inti SBU, pengalaman, atau tenaga ahli belum cukup untuk menilai kebutuhan KSO. Lengkapi atau verifikasi persyaratan tender terlebih dahulu.';
                }

                if ($personnelRecommendationMissing > 0 && $ksoCoreNotFulfilled === 0) {
                    $ksoRecommendationMessage .= ' Catatan: terdapat ' . $personnelRecommendationMissing
                        . ' posisi rekomendasi tenaga ahli SIPRO yang belum memiliki kandidat. Ini masih bersifat indikatif; pertimbangkan KSO hanya apabila posisi tersebut ternyata wajib dan tidak dapat dipenuhi sendiri.';
                }

                $locationComponentScore = $readinessComponents['location']['score'] ?? null;
                if (is_numeric($locationComponentScore) && (float) $locationComponentScore < 100) {
                    $readinessAdvice[] = 'Nilai preferensi lokasi perusahaan saat ini ' . number_format((float) $locationComponentScore, 0, ',', '.')
                        . '%. Karena lokasi perusahaan tidak perlu dimanipulasi, siapkan rencana mobilisasi tenaga, peralatan, logistik, dan dukungan operasional ke lokasi paket.';
                }

                $administrationEvaluation = $readinessEvaluations['administration'] ?? [];
                if (!is_array($administrationEvaluation) || (int) ($administrationEvaluation['total'] ?? 0) === 0) {
                    $readinessAdvice[] = 'Belum ada klausul administrasi resmi yang berhasil diidentifikasi. Periksa kembali dokumen pemilihan dan pastikan dokumen legalitas, pajak, pernyataan, serta administrasi penawaran yang diminta tersedia di Profil Perusahaan.';
                }

                $equipmentEvaluation = $readinessEvaluations['equipment'] ?? [];
                if (!is_array($equipmentEvaluation) || (int) ($equipmentEvaluation['total'] ?? 0) === 0) {
                    $equipmentRecommendationMissing = 0;
                    foreach (($equipmentRecommendations ?? []) as $equipmentRecommendationAdvice) {
                        if (empty($equipmentRecommendationAdvice['candidates'])) {
                            $equipmentRecommendationMissing++;
                        }
                    }
                    $equipmentAdvice = 'Dokumen tender belum menunjukkan persyaratan peralatan utama secara eksplisit. Daftar peralatan SIPRO tetap bersifat rekomendasi, bukan kewajiban tender.';
                    if ($equipmentRecommendationMissing > 0) {
                        $equipmentAdvice .= ' Tinjau ' . $equipmentRecommendationMissing
                            . ' jenis rekomendasi yang belum memiliki inventaris cocok; tambahkan data jika tersedia atau rencanakan dukungan/sewa bila lingkup pekerjaan membutuhkannya.';
                    }
                    $readinessAdvice[] = $equipmentAdvice;
                }

                if (empty($readinessAdvice)) {
                    $readinessAdvice[] = 'Pertahankan kelengkapan dan masa berlaku dokumen serta data Profil Perusahaan. Periksa kembali seluruh klausul tender sebelum penawaran disampaikan.';
                }
            ?>

            <section class="tender-result-panel readiness-summary">
                <div class="readiness-heading">
                    <div>
                        <h4>Ringkasan Kesiapan Perusahaan</h4>
                        <p>
                            Hasil evaluasi kesesuaian persyaratan tender
                            berdasarkan data Profil Perusahaan.
                        </p>
                    </div>
                    <?php if ($readiness): ?>
                        <span class="personnel-status <?= esc($readinessStatusClass); ?>">
                            <?= esc(strtoupper($readinessStatus)); ?>
                        </span>
                    <?php endif; ?>
                </div>

                <?php if ($readiness): ?>
                    <div style="margin-top:16px;display:grid;gap:15px;">
                        <div style="position:relative;overflow:hidden;padding:20px;border:1px solid #c9d9ee;border-radius:18px;background:linear-gradient(120deg,#f0f6ff 0%,#f8fbff 58%,#eef8f6 100%);">
                            <div style="position:absolute;right:-35px;top:-55px;width:190px;height:190px;border-radius:50%;background:rgba(59,130,246,.07);"></div>
                            <div style="position:relative;display:flex;align-items:center;justify-content:space-between;gap:18px;flex-wrap:wrap;">
                                <div style="min-width:220px;flex:1;">
                                    <div style="display:flex;align-items:center;gap:8px;margin-bottom:7px;">
                                        <span style="display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:9px;background:#dceafe;color:#1d4ed8;font-size:15px;">↗</span>
                                        <span style="font-size:11px;font-weight:850;letter-spacing:.09em;color:#315783;text-transform:uppercase;">Persentase Pemenuhan Terukur</span>
                                    </div>
                                    <?php if ($readinessMeasuredPercentage !== null): ?>
                                        <div style="font-size:clamp(36px,5vw,48px);font-weight:900;letter-spacing:-.045em;line-height:1.05;color:#153f75;">
                                            <?= esc(number_format($readinessMeasuredPercentage, 1, ',', '.')); ?><span style="font-size:.55em;color:#3971b8;margin-left:2px;">%</span>
                                        </div>
                                    <?php else: ?>
                                        <div style="font-size:25px;font-weight:850;color:#64748b;">Belum dapat dihitung</div>
                                        <div style="margin-top:7px;font-size:12px;color:#64748b;">Belum ada komponen yang memiliki dasar pengukuran.</div>
                                    <?php endif; ?>
                                </div>
                                <div style="width:112px;height:112px;flex:0 0 112px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:conic-gradient(#3478c8 <?= $readinessMeasuredPercentage !== null ? max(0, min(100, (float) $readinessMeasuredPercentage)) : 0; ?>%,#dce7f3 0);box-shadow:0 5px 18px rgba(35,76,125,.10);">
                                    <div style="width:88px;height:88px;border-radius:50%;background:#f7faff;display:flex;flex-direction:column;align-items:center;justify-content:center;">
                                        <strong style="font-size:20px;line-height:1;color:#1e4d80;">
                                            <?= $readinessMeasuredPercentage !== null ? esc(number_format($readinessMeasuredPercentage, 1, ',', '.') . '%') : '—'; ?>
                                        </strong>
                                        <span style="margin-top:5px;font-size:9px;font-weight:800;letter-spacing:.06em;color:#71849a;text-transform:uppercase;">Pemenuhan</span>
                                    </div>
                                </div>
                            </div>
                            <div class="readiness-measured-note" style="position:relative;margin-top:16px;padding-top:12px;border-top:1px solid rgba(148,177,210,.38);font-size:10.5px;line-height:1.6;color:#60748b;">
                                Dihitung dari rata-rata persentase Kualifikasi SBU, Tenaga Ahli, Pengalaman Perusahaan, Lokasi Perusahaan, Administrasi, dan Peralatan Utama yang memiliki dasar pengukuran. Tenaga Ahli dan Peralatan Utama dapat menggunakan kecocokan rekomendasi SIPRO sebagai pengukuran indikatif; komponen tanpa data yang dapat diukur dikecualikan. Ini bukan skor kesiapan keseluruhan tender.
                            </div>
                        </div>

                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,230px),1fr));gap:10px;">
                            <?php foreach ($readinessMeasuredComponents as $measuredLabel => $measuredComponent): ?>
                                <?php $measuredValue = $measuredComponent['percentage'] !== null ? max(0, min(100, (float) $measuredComponent['percentage'])) : null; ?>
                                <div style="min-width:0;padding:13px 14px;border:1px solid #e1e8f0;border-radius:13px;background:#fff;box-shadow:0 2px 8px rgba(15,23,42,.035);">
                                    <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:8px;">
                                        <strong class="readiness-measured-label" style="font-size:12px;line-height:1.4;color:#334155;"><?= esc($measuredLabel); ?></strong>
                                        <span style="white-space:nowrap;font-size:13px;font-weight:850;color:<?= $measuredValue !== null ? '#1d4f86' : '#94a3b8'; ?>;">
                                            <?= $measuredValue !== null ? esc(number_format($measuredValue, 1, ',', '.') . '%') : '—'; ?>
                                        </span>
                                    </div>
                                    <div style="height:6px;margin:10px 0 8px;overflow:hidden;border-radius:99px;background:#edf2f7;">
                                        <div style="height:100%;width:<?= $measuredValue !== null ? esc((string) $measuredValue) : '0'; ?>%;border-radius:99px;background:<?= $measuredValue !== null ? 'linear-gradient(90deg,#3978bd,#4da99a)' : '#cbd5e1'; ?>;"></div>
                                    </div>
                                    <p class="readiness-measured-detail" style="margin:0;font-size:10.5px;line-height:1.5;color:#718096;"><?= esc($measuredComponent['detail']); ?></p>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div style="padding:15px 17px;border:1px solid #cfe8df;border-radius:14px;background:linear-gradient(120deg,#f3fbf7,#f8fcfa);">
                            <div style="display:flex;align-items:center;gap:8px;margin-bottom:5px;">
                                <span style="display:inline-flex;align-items:center;justify-content:center;width:25px;height:25px;border-radius:8px;background:#d9f0e5;color:#247454;font-size:13px;">✦</span>
                                <strong style="font-size:12px;letter-spacing:.06em;color:#27634e;text-transform:uppercase;">Saran SIPRO</strong>
                            </div>
                            <div style="margin:9px 0 10px;padding:10px 11px;border:1px solid <?= esc($ksoRecommendationStatusBackground); ?>;border-radius:10px;background:#fff;">
                                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                    <strong style="font-size:11px;color:#365b4c;">Rekomendasi kebutuhan KSO:</strong>
                                    <span style="display:inline-block;padding:3px 8px;border-radius:20px;background:<?= esc($ksoRecommendationStatusBackground); ?>;color:<?= esc($ksoRecommendationStatusColor); ?>;font-size:9.5px;font-weight:850;letter-spacing:.04em;">
                                        <?= esc($ksoRecommendationStatus); ?>
                                    </span>
                                </div>
                                <p style="margin:6px 0 0;color:#365b4c;font-size:11px;line-height:1.6;">
                                    <?= esc($ksoRecommendationMessage); ?>
                                </p>
                            </div>
                            <ul style="margin:7px 0 0;padding-left:18px;color:#365b4c;font-size:11.5px;line-height:1.65;">
                                <?php foreach ($readinessAdvice as $advice): ?>
                                    <li style="margin-bottom:5px;"><?= esc($advice); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                    <p>&nbsp;</p>
                    <div class="readiness-section-title">
                        <h5>Rincian Komponen Evaluasi</h5>
                        <p>
                            Status penilaian berdasarkan data yang berhasil diperiksa sistem.
                        </p>
                    </div>
                    <div class="readiness-component-list">
                        <?php foreach ($componentDefinitions as $key => $definition): ?>
                            <?php
                                $component = is_array($readinessComponents[$key] ?? null)
                                    ? $readinessComponents[$key]
                                    : [];

                                $componentStatus = $component['status']
                                    ?? 'Belum Dapat Dinilai';

                                $componentStatusClass = $getReadinessStatusClass(
                                    $componentStatus
                                );

                                $componentScore = $component['score'] ?? null;
                            ?>

                            <div class="readiness-component">
                                <div class="readiness-component-main">
                                    <div>
                                        <strong><?= esc($normalizeDisplayText($definition['label'] ?? null)); ?></strong>
                                        <p><?= esc($normalizeDisplayText($definition['description'] ?? null)); ?></p>
                                    </div>
                                    <span class="personnel-status <?= esc($componentStatusClass); ?>">
                                        <?= esc(strtoupper($componentStatus)); ?>
                                    </span>
                                </div>

                                <div class="readiness-component-detail">
                                    <?php if ($componentScore !== null): ?>
                                        <span>
                                            Skor:
                                            <strong>
                                                <?= esc(number_format((float) $componentScore, 2, ',', '.')); ?>
                                            </strong>
                                        </span>
                                    <?php endif; ?>
                                    <span>
                                        Terpenuhi:
                                        <strong>
                                            <?= (int) ($component['fulfilled'] ?? 0); ?>
                                        </strong>
                                    </span>
                                    <span>
                                        Tidak terpenuhi:
                                        <strong>
                                            <?= (int) ($component['not_fulfilled'] ?? 0); ?>
                                        </strong>
                                    </span>
                                    <span>
                                        Perlu verifikasi:
                                        <strong>
                                            <?= (int) ($component['need_verification'] ?? 0); ?>
                                        </strong>
                                    </span>
                                </div>


                                <!-- RINCIAN PEMERIKSAAN SBU -->
                                <?php if (
                                    $key === 'sbu'
                                    && !empty($component['items'])
                                    && is_array($component['items'])
                                ): ?>
                                    <div class="readiness-item-details">
                                        <h6>Rincian Pemeriksaan SBU</h6>

                                        <div class="readiness-item-list">
                                            <?php foreach ($component['items'] as $item): ?>
                                                <?php
                                                    $itemStatus = $item['status']
                                                        ?? 'Belum Dapat Dinilai';

                                                    $itemStatusClass = $getReadinessStatusClass(
                                                        $itemStatus
                                                    );

                                                    $itemCode = $item['code']
                                                        ?? $item['name']
                                                        ?? 'Persyaratan SBU';

                                                    $itemReason = $item['reason']
                                                        ?? 'Belum tersedia alasan evaluasi.';
                                                ?>

                                                <div class="readiness-item-row">
                                                    <div class="readiness-item-heading">
                                                        <strong><?= esc($itemCode); ?></strong>

                                                        <span class="personnel-status <?= esc($itemStatusClass); ?>">
                                                            <?= esc(strtoupper($itemStatus)); ?>
                                                        </span>
                                                    </div>

                                                    <p><?= esc($itemReason); ?></p>

                                                    <?php
                                                    $itemNameForConflict = strtolower(
                                                        trim($item['name'] ?? $itemCode)
                                                    );

                                                    $itemConflictKey = preg_replace(
                                                        '/[^a-z0-9]/',
                                                        '',
                                                        $itemNameForConflict
                                                    );

                                                    $conflictVariations = $sbuConflictGroups[$itemConflictKey] ?? [];
                                                    ?>

                                                    <?php if (!empty($conflictVariations)): ?>

                                                        <div class="sbu-conflict-detail mt-3">

                                                            <div class="alert alert-warning mb-3">
                                                                <strong>
                                                                    <i class="fas fa-exclamation-triangle"></i>
                                                                    Ditemukan <?= count($conflictVariations); ?> variasi persyaratan SBU
                                                                </strong>

                                                                <div class="small mt-1">
                                                                    Dokumen tender memiliki perbedaan kualifikasi usaha.
                                                                    Periksa setiap dokumen sumber sebelum menetapkan
                                                                    persyaratan yang berlaku.
                                                                </div>
                                                            </div>

                                                            <?php foreach ($conflictVariations as $variationIndex => $variation): ?>

                                                                <?php
                                                                $qualification = $variation['required_qualification'] ?? '-';

                                                                $requiredCodes = $variation['required_codes'] ?? [];

                                                                $sources = $variation['sumber_gabungan']
                                                                    ?? $variation['verifikasi_visual_per_sumber']
                                                                    ?? [];

                                                                if (!is_array($sources)) {
                                                                    $sources = [];
                                                                }
                                                                ?>

                                                                <div class="card mb-3 border">

                                                                    <div class="card-header d-flex justify-content-between align-items-center">
                                                                        <strong>
                                                                            Variasi <?= $variationIndex + 1 ?>
                                                                        </strong>

                                                                        <span class="badge bg-warning text-dark">
                                                                            Konflik Persyaratan
                                                                        </span>
                                                                    </div>

                                                                    <div class="card-body">

                                                                        <div class="mb-2">
                                                                            <small class="text-muted d-block">
                                                                                Kualifikasi Usaha yang Disyaratkan
                                                                            </small>

                                                                            <strong>
                                                                                <?= esc($qualification); ?>
                                                                            </strong>
                                                                        </div>

                                                                        <div class="mb-3">
                                                                            <small class="text-muted d-block">
                                                                                Kode Subklasifikasi SBU
                                                                            </small>

                                                                            <?php if (!empty($requiredCodes)): ?>

                                                                                <?php foreach ($requiredCodes as $code): ?>
                                                                                    <span class="badge bg-primary me-1">
                                                                                        <?= esc($code); ?>
                                                                                    </span>
                                                                                <?php endforeach; ?>

                                                                            <?php else: ?>

                                                                                <span class="text-muted">Tidak ditemukan</span>

                                                                            <?php endif; ?>
                                                                        </div>

                                                                        <div class="mb-3">
                                                                            <small class="text-muted d-block">
                                                                                Ketentuan dalam Dokumen
                                                                            </small>

                                                                            <div>
                                                                                <?= nl2br(esc($variation['ketentuan'] ?? '-')); ?>
                                                                            </div>
                                                                        </div>

                                                                        <hr>

                                                                        <strong class="d-block mb-2">
                                                                            <i class="fas fa-file-pdf text-danger"></i>
                                                                            Sumber Dokumen
                                                                        </strong>

                                                                        <?php if (!empty($sources)): ?>

                                                                            <?php foreach ($sources as $sourceIndex => $source): ?>

                                                                                <?php
                                                                                $sourceDocumentId = (int) ($source['document_id'] ?? 0);

                                                                                $sourceRequirementIndex = (int) (
                                                                                    $source['requirement_index'] ?? -1
                                                                                );

                                                                                $sourceCategory = $source['kategori_persyaratan']
                                                                                    ?? 'persyaratan_sbu';

                                                                                $sourcePages = $source['sumber'] ?? [];

                                                                                $sourceStatusVisual = $source['status_visual']
                                                                                    ?? 'Perlu Verifikasi Visual';

                                                                                $sourceVisualNote = $source['catatan_visual'] ?? '';

                                                                                $sourceStatusId = 'sbu-conflict-status-'
                                                                                    . $variationIndex . '-'
                                                                                    . $sourceIndex . '-'
                                                                                    . $sourceDocumentId;

                                                                                $sourceNoteId = 'sbu-conflict-note-'
                                                                                    . $variationIndex . '-'
                                                                                    . $sourceIndex . '-'
                                                                                    . $sourceDocumentId;
                                                                                ?>

                                                                                <div class="border rounded p-3 mb-3">

                                                                                    <div class="d-flex align-items-start justify-content-between flex-wrap gap-2">

                                                                                        <div>
                                                                                            <strong class="d-block">
                                                                                                <?= esc(
                                                                                                    $source['nama_dokumen']
                                                                                                    ?? 'Dokumen tidak diketahui'
                                                                                                ); ?>
                                                                                            </strong>

                                                                                            <small class="text-muted">
                                                                                                ID Dokumen: <?= $sourceDocumentId; ?>
                                                                                            </small>
                                                                                        </div>


                                                                                    </div>

                                                                                    <?php if (!empty($sourcePages)): ?>

                                                                                        <div class="mt-2">

                                                                                            <?php foreach ($sourcePages as $sourcePage): ?>

                                                                                                <div class="small text-muted">
                                                                                                    Halaman PDF:
                                                                                                    <?= esc($sourcePage['halaman'] ?? '-'); ?>
                                                                                                </div>

                                                                                            <?php endforeach; ?>

                                                                                        </div>

                                                                                    <?php endif; ?>

                                                                                    <hr>


                                                                                </div>

                                                                            <?php endforeach; ?>

                                                                        <?php else: ?>

                                                                            <div class="text-muted small">
                                                                                Informasi sumber dokumen belum tersedia.
                                                                            </div>

                                                                        <?php endif; ?>


                                                                    </div>
                                                                </div>

                                                            <?php endforeach; ?>

                                                        </div>

                                                    <?php endif; ?>

                                                    <?php if (!empty($item['company_sbu'])): ?>
                                                        <div class="readiness-item-company">
                                                            <small>
                                                                SBU Perusahaan:
                                                                <?= esc($item['company_sbu']['sbu_code'] ?? '-'); ?>
                                                                |
                                                                Kualifikasi:
                                                                <?= esc($item['company_sbu']['qualification'] ?? '-'); ?>
                                                            </small>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <!-- RINCIAN PEMERIKSAAN PENGALAMAN PERUSAHAAN -->
                                <?php if (
                                    $key === 'experience'
                                    && !empty($component['items'])
                                    && is_array($component['items'])
                                ): ?>
                                    <div class="readiness-item-details">
                                        <h6>Rincian Pemeriksaan Pengalaman Perusahaan</h6>

                                        <div class="readiness-item-list">
                                            <?php foreach ($component['items'] as $item): ?>
                                                <?php
                                                    $itemStatus = $item['status']
                                                        ?? 'Belum Dapat Dinilai';

                                                    $itemStatusClass = $getReadinessStatusClass(
                                                        $itemStatus
                                                    );

                                                    $itemName = $item['name']
                                                        ?? $item['nama']
                                                        ?? 'Persyaratan Pengalaman';

                                                    $itemReason = $item['reason']
                                                        ?? 'Belum tersedia alasan evaluasi.';

                                                    $companyExperience = $item['company_experience']
                                                        ?? [];

                                                    /*
                                                     * Normalisasi data pengalaman.
                                                     * Mendukung satu data maupun daftar pengalaman.
                                                     */
                                                    $companyExperiences = [];

                                                    if (is_array($companyExperience) && !empty($companyExperience)) {
                                                        if (
                                                            isset($companyExperience['id'])
                                                            || isset($companyExperience['project_name'])
                                                            || isset($companyExperience['classification_code'])
                                                        ) {
                                                            $companyExperiences[] = $companyExperience;
                                                        } else {
                                                            $companyExperiences = array_filter(
                                                                $companyExperience,
                                                                'is_array'
                                                            );
                                                        }
                                                    }
                                                ?>

                                                <div class="readiness-item-row">
                                                    <div class="readiness-item-heading">
                                                        <strong><?= esc($itemName); ?></strong>

                                                        <span class="personnel-status <?= esc($itemStatusClass); ?>">
                                                            <?= esc(strtoupper($itemStatus)); ?>
                                                        </span>
                                                    </div>

                                                    <p><?= esc($itemReason); ?></p>

                                                    <?php if (!empty($companyExperiences)): ?>
                                                        <?php foreach ($companyExperiences as $experience): ?>
                                                            <?php
                                                                $projectName = $experience['project_name']
                                                                    ?? $experience['nama_pekerjaan']
                                                                    ?? '-';

                                                                $workType = $experience['work_type']
                                                                    ?? $experience['jenis_pekerjaan']
                                                                    ?? '-';

                                                                $classificationCode = $experience['classification_code']
                                                                    ?? $experience['kode_klasifikasi']
                                                                    ?? '-';

                                                                $contractValue = $experience['contract_value']
                                                                    ?? $experience['nilai_kontrak']
                                                                    ?? null;

                                                                $completionYear = $experience['completion_year']
                                                                    ?? $experience['tahun_penyelesaian']
                                                                    ?? '-';

                                                                $experienceStatus = $experience['status']
                                                                    ?? '-';

                                                                $formattedContractValue = '-';

                                                                if (
                                                                    $contractValue !== null
                                                                    && $contractValue !== ''
                                                                ) {
                                                                    $formattedContractValue = 'Rp '
                                                                        . number_format(
                                                                            (float) $contractValue,
                                                                            0,
                                                                            ',',
                                                                            '.'
                                                                        );
                                                                }
                                                            ?>

                                                            <div class="readiness-item-company">
                                                                <small>
                                                                    <strong>
                                                                        <?= esc($projectName); ?>
                                                                    </strong>
                                                                    <br>

                                                                    Jenis Pekerjaan:
                                                                    <?= esc($workType); ?>
                                                                    <br>

                                                                    Kode Klasifikasi:
                                                                    <?= esc($classificationCode); ?>
                                                                    <br>

                                                                    Nilai Kontrak:
                                                                    <?= esc($formattedContractValue); ?>
                                                                    <br>

                                                                    Tahun Penyelesaian:
                                                                    <?= esc($completionYear); ?>
                                                                    <br>

                                                                    Status:
                                                                    <?= esc($experienceStatus); ?>
                                                                </small>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>




                                <?php if (!empty($component['note'])): ?>
                                    <p class="readiness-component-note">
                                        <?= esc($normalizeDisplayText($component['note'] ?? null)); ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <?php if ($key === 'sbu' && !empty($personnelRecommendations) && is_array($personnelRecommendations)): ?>
                                <!-- PANEL TENAGA AHLI SIPRO: KARTU TERPISAH SETELAH KUALIFIKASI SBU -->
                                <div class="readiness-component readiness-personnel-recommendations">
                                    <div class="readiness-component-main">
                                        <div>
                                            <strong>Tenaga Ahli</strong>
                                            <p>Rekomendasi posisi tenaga ahli SIPRO yang dicocokkan dengan data Profil Perusahaan.</p>
                                        </div>
                                        <span class="personnel-status verification">REKOMENDASI SIPRO</span>
                                    </div>
                                    <div class="readiness-component-detail" style="margin-top:10px;">
                                        <span>Skor: <strong><?= number_format($personnelRecommendationTotal > 0 ? ($personnelRecommendationFulfilled / $personnelRecommendationTotal) * 100 : 0, 2, ',', '.'); ?></strong></span>
                                        <span>Terpenuhi: <strong><?= (int) $personnelRecommendationFulfilled; ?></strong></span>
                                        <span>Tidak terpenuhi: <strong><?= max(0, (int) $personnelRecommendationTotal - (int) $personnelRecommendationFulfilled); ?></strong></span>
                                        <span>Perlu verifikasi: <strong>0</strong></span>
                                    </div>
                                    <div class="readiness-item-details" style="margin-top:12px;">
                                        <p style="margin:0 0 12px;color:#64748b;font-size:12px;line-height:1.6;">
                                            Satu kandidat ditampilkan untuk setiap posisi. Status di bawah menunjukkan ketersediaan kandidat terhadap rekomendasi SIPRO, bukan pemenuhan persyaratan wajib tender dan tidak memengaruhi skor kesiapan.
                                        </p>
                                        <div class="readiness-item-list">
                                            <?php foreach ($personnelRecommendations as $recommendation): ?>
                                                <?php
                                                    $recommendationCandidates = is_array($recommendation['candidates'] ?? null)
                                                        ? $recommendation['candidates']
                                                        : [];
                                                    if (count($recommendationCandidates) > 1) {
                                                        usort($recommendationCandidates, static function ($a, $b) {
                                                            $aPositionMatch = ($a['_recommendation_match'] ?? '') === 'Jabatan profil sesuai' ? 0 : 1;
                                                            $bPositionMatch = ($b['_recommendation_match'] ?? '') === 'Jabatan profil sesuai' ? 0 : 1;
                                                            if ($aPositionMatch !== $bPositionMatch) return $aPositionMatch <=> $bPositionMatch;
                                                            $aCertificate = ($a['_certificate_status'] ?? '') === 'Sertifikat masih berlaku' ? 0 : 1;
                                                            $bCertificate = ($b['_certificate_status'] ?? '') === 'Sertifikat masih berlaku' ? 0 : 1;
                                                            if ($aCertificate !== $bCertificate) return $aCertificate <=> $bCertificate;
                                                            return strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
                                                        });
                                                    }
                                                    $selectedCandidate = !empty($recommendationCandidates) ? reset($recommendationCandidates) : null;
                                                    $recommendationPosition = trim((string) ($recommendation['position'] ?? 'Posisi tenaga ahli'));
                                                    $recommendationCompetency = trim((string) ($recommendation['competency'] ?? ''));
                                                    $candidateValidUntil = trim((string) ($selectedCandidate['valid_until'] ?? ''));
                                                    $hasCandidate = is_array($selectedCandidate);
                                                    $recommendationStatus = $hasCandidate ? 'TERPENUHI' : 'BELUM DAPAT DINILAI';
                                                    $recommendationStatusClass = $hasCandidate ? 'fulfilled' : 'not-assessed';
                                                ?>
                                                <div class="readiness-item-row">
                                                    <div class="readiness-item-heading">
                                                        <strong><?= esc($recommendationPosition); ?></strong>
                                                        <span class="personnel-status <?= esc($recommendationStatusClass); ?>"><?= esc($recommendationStatus); ?></span>
                                                    </div>
                                                    <?php if ($recommendationCompetency !== ''): ?>
                                                        <p><?= esc($recommendationCompetency); ?></p>
                                                    <?php endif; ?>
                                                    <?php if ($hasCandidate): ?>
                                                        <div class="readiness-item-company">
                                                            <small>
                                                                <strong><?= esc($selectedCandidate['name'] ?? 'Nama belum tersedia'); ?></strong>
                                                                <?php if (!empty($selectedCandidate['position'])): ?>
                                                                    | Jabatan Profil: <?= esc($selectedCandidate['position']); ?>
                                                                <?php endif; ?>
                                                                <br>
                                                                SKK: <?= esc($selectedCandidate['skk_name'] ?? '-'); ?>
                                                                <?= !empty($selectedCandidate['skk_code']) ? ' (' . esc($selectedCandidate['skk_code']) . ')' : ''; ?>
                                                                | Jenjang: <?= esc($selectedCandidate['level'] ?? '-'); ?>
                                                                <br>
                                                                Kecocokan: <?= esc($selectedCandidate['_recommendation_match'] ?? 'Kompetensi profil berkaitan'); ?>
                                                                | Status: <?= esc($selectedCandidate['_certificate_status'] ?? 'Status sertifikat belum diketahui'); ?>
                                                                <?php if ($candidateValidUntil !== ''): ?>
                                                                    <br>Masa berlaku: <?= esc($candidateValidUntil); ?>
                                                                <?php endif; ?>
                                                            </small>
                                                        </div>
                                                    <?php else: ?>
                                                        <p style="margin:0;color:#64748b;font-size:12px;">Belum ada kandidat yang sesuai di profil perusahaan.</p>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>

                        <?php foreach ($additionalDefinitions as $key => $definition): ?>
                            <?php
                                $component = is_array($readinessEvaluations[$key] ?? null)
                                    ? $readinessEvaluations[$key]
                                    : [];

                                $isIndicativeEquipment = (
                                    $key === 'equipment'
                                    && empty($component['items'])
                                    && !empty($equipmentRecommendations)
                                );

                                $componentStatus = $isIndicativeEquipment
                                    ? 'Rekomendasi SIPRO · Indikatif'
                                    : ($component['status'] ?? 'Belum Dapat Dinilai');

                                $componentStatusClass = $getReadinessStatusClass(
                                    $componentStatus
                                );
                                $componentDisplayLabel = $isIndicativeEquipment
                                    ? 'Kecocokan Inventaris Peralatan (Indikatif)'
                                    : ($definition['label'] ?? null);
                                $componentDisplayDescription = $isIndicativeEquipment
                                    ? 'Pencocokan inventaris terhadap saran peralatan SIPRO. Bukan persyaratan wajib tender dan tidak menentukan status kesiapan.'
                                    : ($definition['description'] ?? null);
                            ?>

                            <div class="readiness-component">
                                <div class="readiness-component-main">
                                    <div>
                                        <strong><?= esc($normalizeDisplayText($componentDisplayLabel)); ?></strong>
                                        <p><?= esc($normalizeDisplayText($componentDisplayDescription)); ?></p>
                                    </div>
                                    <span class="personnel-status <?= esc($componentStatusClass); ?>">
                                        <?= esc(strtoupper($componentStatus)); ?>
                                    </span>
                                </div>
                                <?php
                                    $displayFulfilled = (int) ($component['fulfilled'] ?? 0);
                                    $displayNotFulfilled = (int) ($component['not_fulfilled'] ?? 0);
                                    $displayNeedVerification = (int) ($component['need_verification'] ?? 0);

                                ?>
                                <?php if ($key === 'administration'): ?>
                                    <?php
                                        // Hitung hanya persyaratan yang benar-benar berlaku.
                                        // Item kondisional/opsional tidak masuk skor sebelum dinyatakan berlaku.
                                        $adminEvaluationItems = is_array($component['items'] ?? null) ? $component['items'] : [];
                                        if (!empty($adminEvaluationItems)) {
                                            $displayFulfilled = 0;
                                            $displayNotFulfilled = 0;
                                            $displayNeedVerification = 0;
                                            foreach ($adminEvaluationItems as $adminEvaluationItem) {
                                                if (!is_array($adminEvaluationItem)) { continue; }
                                                $adminEvaluationStatus = $adminEvaluationItem['status'] ?? 'Perlu Verifikasi';
                                                if ($adminEvaluationStatus === 'Kondisional' || $adminEvaluationStatus === 'Tidak Wajib') {
                                                    continue;
                                                }

                                                if ($adminEvaluationStatus === 'Terpenuhi') {
                                                    $displayFulfilled++;
                                                } elseif ($adminEvaluationStatus === 'Tidak Terpenuhi') {
                                                    $displayNotFulfilled++;
                                                } else {
                                                    $displayNeedVerification++;
                                                }
                                            }
                                        }
                                        $administrationDisplayTotal = $displayFulfilled + $displayNotFulfilled + $displayNeedVerification;
                                        $administrationDisplayScore = $administrationDisplayTotal > 0
                                            ? ($displayFulfilled / $administrationDisplayTotal) * 100
                                            : null;
                                    ?>
                                <?php endif; ?>
                                <div class="readiness-component-detail">
                                    <?php if ($key === 'administration'): ?>
                                        <span>Skor: <strong><?= $administrationDisplayScore !== null ? number_format($administrationDisplayScore, 2, ',', '.') : 'Belum dapat dinilai'; ?></strong></span>
                                    <?php endif; ?>
                                    <?php if ($isIndicativeEquipment): ?>
                                        <span>Kecocokan inventaris rekomendasi:
                                            <strong><?= (int) $equipmentRecommendationFulfilled; ?> dari <?= (int) $equipmentRecommendationTotal; ?></strong>
                                        </span>
                                        <?php if ($equipmentMeasuredPercentage !== null): ?>
                                            <span>Persentase indikatif:
                                                <strong><?= number_format((float) $equipmentMeasuredPercentage, 2, ',', '.'); ?>%</strong>
                                            </span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <?php if ($key === 'equipment'): ?>
                                            <?php $equipmentDisplayScore = $equipmentOfficialPercentage; ?>
                                            <?php if ($equipmentDisplayScore !== null): ?>
                                                <span>Skor: <strong><?= number_format($equipmentDisplayScore, 2, ',', '.'); ?></strong></span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <span>
                                            Terpenuhi:
                                            <strong><?= $displayFulfilled; ?></strong>
                                        </span>
                                        <span>
                                            Tidak terpenuhi:
                                            <strong><?= $displayNotFulfilled; ?></strong>
                                        </span>
                                        <span>
                                            Perlu verifikasi:
                                            <strong><?= $displayNeedVerification; ?></strong>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <?php if (
                                    $key === 'equipment'
                                    && empty($component['items'])
                                    && !empty($equipmentRecommendations)
                                ): ?>
                                    <div class="equipment-sipro-intro" style="margin-top:14px;padding:12px 14px;border:1px solid #cfe8e5;border-radius:9px;background:#f7fcfb;color:#365b58;font-size:12px;line-height:1.6;">
                                        <strong>Saran Peralatan SIPRO</strong><br>
                                        Dokumen yang dianalisis belum menunjukkan persyaratan peralatan utama secara eksplisit. Daftar berikut merupakan rekomendasi awal berdasarkan lingkup pekerjaan, <strong>bukan persyaratan wajib tender</strong>, dan tidak memengaruhi skor kesiapan.
                                    </div>
                                    <div class="personnel-table-wrapper equipment-sipro-table" style="overflow-x:auto;margin-top:10px;">
                                        <table class="personnel-requirements-table" style="min-width:820px;">
                                            <thead>
                                                <tr>
                                                    <th style="min-width:190px;">Peralatan / Saran</th>
                                                    <th style="min-width:260px;">Fungsi dalam Pekerjaan</th>
                                                    <th style="min-width:210px;">Inventaris Profil Perusahaan</th>
                                                    <th style="min-width:100px;">Jumlah</th>
                                                    <th style="min-width:170px;">Kondisi / Ketersediaan</th>
                                                    <th style="min-width:140px;">Kepemilikan</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($equipmentRecommendations as $equipmentRecommendation): ?>
                                                    <?php
                                                        $equipmentCandidates = is_array($equipmentRecommendation['candidates'] ?? null)
                                                            ? $equipmentRecommendation['candidates']
                                                            : [];
                                                    ?>
                                                    <?php if (!empty($equipmentCandidates)): ?>
                                                        <?php foreach ($equipmentCandidates as $candidateIndex => $candidate): ?>
                                                            <?php if (!is_array($candidate)) { continue; } ?>
                                                            <tr>
                                                                <?php if ($candidateIndex === 0): ?>
                                                                    <td rowspan="<?= count($equipmentCandidates); ?>" style="vertical-align:middle;">
                                                                        <strong><?= esc($equipmentRecommendation['name'] ?? 'Peralatan'); ?></strong>
                                                                        <div style="margin-top:3px;font-size:11px;color:#64748b;">Saran SIPRO · indikatif</div>
                                                                    </td>
                                                                    <td rowspan="<?= count($equipmentCandidates); ?>" style="font-size:12px;line-height:1.5;vertical-align:middle;">
                                                                        <?= esc($equipmentRecommendation['purpose'] ?? '-'); ?>
                                                                    </td>
                                                                <?php endif; ?>
                                                                <td>
                                                                    <strong><?= esc($candidate['equipment_name'] ?? 'Peralatan perusahaan'); ?></strong>
                                                                    <?php if (!empty($candidate['brand']) || !empty($candidate['model'])): ?>
                                                                        <div style="font-size:11px;color:#64748b;"><?= esc(trim(($candidate['brand'] ?? '') . ' ' . ($candidate['model'] ?? ''))); ?></div>
                                                                    <?php endif; ?>
                                                                    <?php if (!empty($candidate['capacity'])): ?>
                                                                        <div style="font-size:11px;color:#64748b;">Kapasitas: <?= esc($candidate['capacity']); ?></div>
                                                                    <?php endif; ?>
                                                                </td>
                                                                <td style="font-size:12px;">
                                                                    <?= esc($candidate['quantity'] ?? '-'); ?> <?= esc($candidate['unit'] ?? 'unit'); ?>
                                                                </td>
                                                                <td style="font-size:12px;">
                                                                    <?= !empty($candidate['condition']) ? esc(ucwords(str_replace('_', ' ', (string) $candidate['condition']))) : 'Kondisi belum tercatat'; ?>
                                                                    <div style="font-size:11px;color:#64748b;margin-top:3px;">
                                                                        Ketersediaan: <?= !empty($candidate['availability_status']) ? esc(ucwords(str_replace('_', ' ', (string) $candidate['availability_status']))) : 'Belum tercatat'; ?>
                                                                    </div>
                                                                </td>
                                                                <td style="font-size:12px;">
                                                                    <?= !empty($candidate['ownership_status']) ? esc(ucwords(str_replace('_', ' ', (string) $candidate['ownership_status']))) : 'Belum tercatat'; ?>
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    <?php else: ?>
                                                        <tr>
                                                            <td>
                                                                <strong><?= esc($equipmentRecommendation['name'] ?? 'Peralatan'); ?></strong>
                                                                <div style="margin-top:3px;font-size:11px;color:#64748b;">Saran SIPRO · indikatif</div>
                                                            </td>
                                                            <td style="font-size:12px;line-height:1.5;">
                                                                <?= esc($equipmentRecommendation['purpose'] ?? '-'); ?>
                                                            </td>
                                                            <td colspan="4" style="font-size:12px;color:#9a3412;">
                                                                Belum ada inventaris yang sesuai di profil perusahaan.
                                                            </td>
                                                        </tr>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                    <p class="equipment-sipro-note" style="font-size:11px;color:#64748b;margin:10px 0 0;">
                                        Rekomendasi ini bersifat indikatif. Jenis, kapasitas, jumlah, dan kebutuhan aktual harus ditentukan kembali berdasarkan BOQ, gambar, spesifikasi teknis, serta metode pelaksanaan.
                                    </p>
                                <?php endif; ?>


                                <?php if ($key === 'administration'): ?>
                                    <?php
                                        $profileAdministrationDocuments = $component['profile_documents'] ?? ($companyAdministrationDocuments ?? []);
                                        if (!is_array($profileAdministrationDocuments)) {
                                            $profileAdministrationDocuments = [];
                                        }

                                        // Tampilkan satu baris per jenis dokumen. Jika ada duplikat kode,
                                        // pilih record dengan informasi paling lengkap tanpa menilai status verifikasi.
                                        $profileAdministrationDocumentsByCode = [];
                                        $profileAdministrationDocumentsWithoutCode = [];
                                        foreach ($profileAdministrationDocuments as $profileAdminCandidate) {
                                            if (!is_array($profileAdminCandidate)) {
                                                continue;
                                            }

                                            $candidateCode = strtoupper(trim((string) ($profileAdminCandidate['document_code'] ?? '')));
                                            if ($candidateCode === '') {
                                                $profileAdministrationDocumentsWithoutCode[] = $profileAdminCandidate;
                                                continue;
                                            }

                                            $candidateCompleteness = 0;
                                            foreach (['document_number', 'valid_until', 'notes'] as $candidateField) {
                                                if (trim((string) ($profileAdminCandidate[$candidateField] ?? '')) !== '') {
                                                    $candidateCompleteness++;
                                                }
                                            }

                                            $currentRecord = $profileAdministrationDocumentsByCode[$candidateCode] ?? null;
                                            $currentCompleteness = 0;
                                            if (is_array($currentRecord)) {
                                                foreach (['document_number', 'valid_until', 'notes'] as $currentField) {
                                                    if (trim((string) ($currentRecord[$currentField] ?? '')) !== '') {
                                                        $currentCompleteness++;
                                                    }
                                                }
                                            }

                                            if (!is_array($currentRecord) || $candidateCompleteness > $currentCompleteness) {
                                                $profileAdministrationDocumentsByCode[$candidateCode] = $profileAdminCandidate;
                                            }
                                        }
                                        $profileAdministrationDocuments = array_merge(
                                            array_values($profileAdministrationDocumentsByCode),
                                            $profileAdministrationDocumentsWithoutCode
                                        );

                                        // Pindahkan status TERPENUHI ke daftar dokumen profil.
                                        // Kode diambil dari dokumen yang sudah cocok oleh evaluator.
                                        $administrationFulfilledCodes = [];
                                        $administrationEvaluationItems = is_array($component['items'] ?? null)
                                            ? $component['items']
                                            : [];

                                        foreach ($administrationEvaluationItems as $administrationEvaluationItem) {
                                            if (!is_array($administrationEvaluationItem)
                                                || ($administrationEvaluationItem['status'] ?? '') !== 'Terpenuhi'
                                            ) {
                                                continue;
                                            }

                                            $matchedAdministrationDocuments = $administrationEvaluationItem['company_documents'] ?? [];
                                            if (!is_array($matchedAdministrationDocuments)) {
                                                continue;
                                            }

                                            foreach ($matchedAdministrationDocuments as $matchedAdministrationDocument) {
                                                if (!is_array($matchedAdministrationDocument)) {
                                                    continue;
                                                }

                                                $matchedCode = strtoupper(trim((string) ($matchedAdministrationDocument['document_code'] ?? '')));
                                                if ($matchedCode !== '') {
                                                    $administrationFulfilledCodes[$matchedCode] = true;
                                                }
                                            }
                                        }
                                    ?>
                                    <div class="readiness-item-details" style="margin-top:14px;">
                                        <h6>Dokumen Administrasi Profil Perusahaan</h6>
                                        <p style="margin:0 0 12px;color:#64748b;font-size:11.5px;line-height:1.6;">
                                            Jenis dokumen yang cocok ditandai <strong style="color:#047857;">TERPENUHI</strong>. Verifikasi berkas tetap dilakukan di menu Profil Perusahaan.
                                        </p>
                                        <?php if (!empty($profileAdministrationDocuments)): ?>
                                            <div style="display:grid;gap:7px;margin-bottom:12px;">
                                                <?php foreach ($profileAdministrationDocuments as $profileAdminDoc): ?>
                                                    <?php if (!is_array($profileAdminDoc)) { continue; } ?>
                                                    <?php
                                                        $profileAdminNotes = (string) ($profileAdminDoc['notes'] ?? '');
                                                        $profileAdminSimulation = preg_match('/\b(simulasi|data contoh|bukan dokumen resmi)\b/i', $profileAdminNotes) === 1;
                                                        $profileAdminCode = strtoupper(trim((string) ($profileAdminDoc['document_code'] ?? '')));
                                                        $profileAdminFulfilled = $profileAdminCode !== ''
                                                            && isset($administrationFulfilledCodes[$profileAdminCode]);
                                                    ?>
                                                    <div class="profile-admin-doc-card" style="padding:8px 9px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:7px;font-size:11px;color:#334155;line-height:1.7;">
                                                        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                                                            <strong class="profile-admin-doc-title" style="display:block;min-width:0;"><?= esc($profileAdminDoc['document_name'] ?? 'Dokumen profil'); ?><?php if ($profileAdminCode !== ''): ?> · <?= esc($profileAdminCode); ?><?php endif; ?></strong>
                                                            <?php if ($profileAdminFulfilled): ?>
                                                                <span class="profile-admin-doc-badge" style="display:inline-block;flex:0 0 auto;margin-left:auto;margin-top:0;white-space:nowrap;padding:2px 7px;border-radius:12px;background:#d1fae5;color:#047857;font-size:9px;font-weight:700;letter-spacing:.3px;">TERPENUHI</span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <?php if (!empty($profileAdminDoc['document_number'])): ?><br>Nomor: <?= esc($profileAdminDoc['document_number']); ?><?php endif; ?>
                                                        <br>Status verifikasi: <?= esc($profileAdminDoc['verification_status'] ?? '-'); ?> · Status data: <?= esc($profileAdminDoc['status'] ?? '-'); ?>
                                                        <?php if (!empty($profileAdminDoc['valid_until'])): ?><br>Berlaku sampai: <?= esc(date('d-m-Y', strtotime($profileAdminDoc['valid_until']))); ?><?php endif; ?>
                                                        <?php if ($profileAdminSimulation): ?><br><strong style="color:#b45309;">DATA SIMULASI — bukan dokumen resmi</strong><?php endif; ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php else: ?>
                                            <p class="profile-admin-doc-empty" style="font-size:11px;color:#94a3b8;">Belum ada dokumen administrasi yang tersimpan pada Profil Perusahaan.</p>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if ($key === 'equipment' && !empty($component['items']) && is_array($component['items'])): ?>
                                    <?php
                                        $equipmentGroups = [
                                            'Terpenuhi' => [],
                                            'Tidak Terpenuhi' => [],
                                            'Perlu Verifikasi' => [],
                                        ];

                                        foreach ($component['items'] as $equipmentItem) {
                                            if (!is_array($equipmentItem)) {
                                                continue;
                                            }

                                            $equipmentItemStatus = $equipmentItem['status'] ?? 'Perlu Verifikasi';
                                            if (!isset($equipmentGroups[$equipmentItemStatus])) {
                                                $equipmentItemStatus = 'Perlu Verifikasi';
                                            }

                                            $equipmentGroups[$equipmentItemStatus][] = $equipmentItem;
                                        }

                                        $equipmentGroupStyles = [
                                            'Terpenuhi' => [
                                                'border' => '#a7f3d0',
                                                'background' => '#ecfdf5',
                                                'color' => '#047857',
                                                'icon' => 'fa-check-circle',
                                            ],
                                            'Tidak Terpenuhi' => [
                                                'border' => '#fecaca',
                                                'background' => '#fef2f2',
                                                'color' => '#b91c1c',
                                                'icon' => 'fa-times-circle',
                                            ],
                                            'Perlu Verifikasi' => [
                                                'border' => '#fde68a',
                                                'background' => '#fffbeb',
                                                'color' => '#b45309',
                                                'icon' => 'fa-exclamation-circle',
                                            ],
                                        ];
                                    ?>

                                    <div class="readiness-item-details equipment-readiness-details" style="margin-top:14px;">
                                        <h6>Daftar Kesesuaian Inventaris Peralatan</h6>
                                        <p style="margin:0 0 12px;color:#64748b;font-size:11.5px;line-height:1.6;">
                                            Daftar berikut memperlihatkan hasil pencocokan setiap indikasi peralatan tender dengan inventaris perusahaan.
                                        </p>

                                        <?php foreach ($equipmentGroups as $equipmentGroupStatus => $equipmentGroupItems): ?>
                                            <?php $groupStyle = $equipmentGroupStyles[$equipmentGroupStatus]; ?>
                                            <section style="margin-top:12px;border:1px solid <?= esc($groupStyle['border']); ?>;border-radius:9px;overflow:hidden;">
                                                <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px;background:<?= esc($groupStyle['background']); ?>;color:<?= esc($groupStyle['color']); ?>;">
                                                    <strong style="font-size:12.5px;">
                                                        <i class="fas <?= esc($groupStyle['icon']); ?>" style="margin-right:5px;"></i>
                                                        <?= esc($equipmentGroupStatus); ?>
                                                    </strong>
                                                    <span style="font-size:11px;font-weight:700;"><?= count($equipmentGroupItems); ?> peralatan</span>
                                                </div>

                                                <?php if (!empty($equipmentGroupItems)): ?>
                                                    <div style="padding:4px 12px;background:#fff;">
                                                        <?php foreach ($equipmentGroupItems as $equipmentItemIndex => $equipmentItem): ?>
                                                            <?php
                                                                $equipmentItemName = $equipmentItem['name']
                                                                    ?? $equipmentItem['nama']
                                                                    ?? 'Peralatan';
                                                                $equipmentItemReason = $equipmentItem['reason']
                                                                    ?? 'Belum tersedia alasan evaluasi.';
                                                                $matchedCompanyEquipments = $equipmentItem['company_equipments'] ?? [];
                                                                if (!is_array($matchedCompanyEquipments)) {
                                                                    $matchedCompanyEquipments = [];
                                                                }
                                                            ?>
                                                            <div style="padding:11px 0;<?= $equipmentItemIndex < count($equipmentGroupItems) - 1 ? 'border-bottom:1px solid #eef2f7;' : ''; ?>">
                                                                <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                                                                    <strong style="font-size:12.5px;color:#172b4d;"><?= esc($equipmentItemName); ?></strong>
                                                                    <span style="font-size:10px;font-weight:700;color:<?= esc($groupStyle['color']); ?>;white-space:nowrap;"><?= esc(strtoupper($equipmentGroupStatus)); ?></span>
                                                                </div>
                                                                <p style="margin:5px 0 0;color:#475569;font-size:11.5px;line-height:1.6;"><?= esc($equipmentItemReason); ?></p>

                                                                <?php if (!empty($matchedCompanyEquipments)): ?>
                                                                    <div style="margin-top:7px;padding:8px 9px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:7px;">
                                                                        <div style="font-size:10px;font-weight:700;color:#64748b;margin-bottom:5px;">INVENTARIS TERKAIT</div>
                                                                        <?php foreach ($matchedCompanyEquipments as $matchedEquipment): ?>
                                                                            <?php if (!is_array($matchedEquipment)) { continue; } ?>
                                                                            <div style="font-size:11px;color:#334155;line-height:1.6;">
                                                                                <strong><?= esc($matchedEquipment['equipment_name'] ?? 'Peralatan perusahaan'); ?></strong>
                                                                                <span> · <?= esc((string) ($matchedEquipment['quantity'] ?? '-')); ?> unit</span>
                                                                                <?php if (!empty($matchedEquipment['capacity'])): ?>
                                                                                    <span> · <?= esc($matchedEquipment['capacity']); ?></span>
                                                                                <?php endif; ?>
                                                                                <?php if (!empty($matchedEquipment['ownership_status'])): ?>
                                                                                    <span> · Kepemilikan: <?= esc(ucwords(str_replace('_', ' ', (string) $matchedEquipment['ownership_status']))); ?></span>
                                                                                <?php endif; ?>
                                                                            </div>
                                                                        <?php endforeach; ?>
                                                                    </div>
                                                                <?php endif; ?>

                                                                <?php if (!empty($equipmentItem['quantity_assessment'])): ?>
                                                                    <small style="display:block;margin-top:5px;color:#64748b;font-size:10.5px;">
                                                                        <?= esc($equipmentItem['quantity_assessment']); ?>
                                                                    </small>
                                                                <?php endif; ?>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php else: ?>
                                                    <div style="padding:10px 12px;background:#fff;color:#94a3b8;font-size:11px;">Tidak ada peralatan pada kategori ini.</div>
                                                <?php endif; ?>
                                            </section>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($component['note'])): ?>
                                    <p class="readiness-component-note">
                                        <?= esc($normalizeDisplayText($component['note'] ?? null)); ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>


                <?php if (
                    (int) ($readinessSummary['not_fulfilled'] ?? 0) > 0
                    || (int) ($readinessSummary['need_verification'] ?? 0) > 0
                ): ?>

                    <div class="readiness-caution">
                        <i class="fas fa-info-circle"></i>
                        <p>
                            Ringkasan kesiapan perusahaan mencakup pemeriksaan
                            SBU, pengalaman perusahaan, tenaga ahli, dan
                            persyaratan administrasi.

                            Masih terdapat persyaratan yang belum terpenuhi
                            atau memerlukan verifikasi. Status kesiapan
                            perusahaan belum dapat ditetapkan secara final
                            sebelum pemeriksaan tersebut diselesaikan.

                            Evaluasi lokasi perusahaan dan peralatan utama
                            tetap disajikan secara terpisah sebagai informasi
                            pendukung dalam pengambilan keputusan.
                        </p>
                    </div>

                <?php else: ?>

                    <div class="readiness-success">
                        <i class="fas fa-check-circle"></i>
                        <p>
                            Tidak terdapat kekurangan atau kebutuhan verifikasi
                            pada persyaratan yang masuk dalam ringkasan kesiapan
                            perusahaan, yaitu SBU, pengalaman perusahaan,
                            tenaga ahli, dan administrasi.

                            Evaluasi lokasi perusahaan dan peralatan utama
                            tetap menjadi informasi pendukung yang perlu
                            diperhatikan dalam pengambilan keputusan.
                            Hasil ini mengacu pada cakupan data yang tersedia.
                        </p>
                    </div>

                <?php endif; ?>


                <?php else: ?>
                    <div class="personnel-empty">
                        <div class="personnel-empty-icon">
                            <i class="fas fa-chart-pie"></i>
                        </div>
                        <h5>Analisis Kesiapan Belum Tersedia</h5>

                        <p>
                            Evaluasi kesiapan perusahaan belum dapat dijalankan.
                            Pastikan dokumen tender berhasil diekstraksi dan
                            Profil Perusahaan tersedia.
                        </p>
                    </div>
                <?php endif; ?>
            </section>



                <section class="tender-kso-action">
                    <div>
                        <h4>Butuh Mitra untuk Memenuhi Persyaratan Tender?</h4>
                        <p>
                            Temukan calon mitra KSO berdasarkan kekurangan
                            kualifikasi, SBU, tenaga ahli, dan pengalaman perusahaan.
                        </p>
                    </div>
                    <?php if (!empty($package['id'])): ?>
                        <a
                            href="<?= site_url('kso') . '?' . http_build_query(array_filter([
                                'package_id' => (int) $package['id'],
                                'skenario' => $activeScenarioId,
                            ], static function ($value) {
                                return $value !== '' && $value !== null;
                            })) ?>"
                            class="tender-primary-btn"
                            style="display:inline-block;text-decoration:none;text-align:center;"
                        >
                            Cari Mitra KSO
                        </a>
                    <?php else: ?>
                        <button type="button" class="tender-primary-btn" disabled>
                            Pilih Paket Tender Terlebih Dahulu
                        </button>
                    <?php endif; ?>
                </section>


            </div>
            <div class="sipro-analysis-pane" id="siproPaneHasil" role="tabpanel" aria-labelledby="siproTabHasil" hidden>
<?php
/**
 * Ringkasan perbandingan persyaratan tender dengan Profil Perusahaan.
 * Data berasal dari TenderReadinessEvaluationService; tidak membuat
 * persyaratan tender baru dan tidak memakai rekomendasi indikatif SIPRO.
 */
$executiveEvaluation = is_array($readinessEvaluation ?? null)
    ? $readinessEvaluation
    : [];
$executiveComponents = is_array($executiveEvaluation['components'] ?? null)
    ? $executiveEvaluation['components']
    : [];
$sbuEvaluation = is_array($executiveComponents['sbu'] ?? null)
    ? $executiveComponents['sbu']
    : [];
$personnelEvaluation = is_array($executiveComponents['personnel'] ?? null)
    ? $executiveComponents['personnel']
    : [];
$sbuItems = is_array($sbuEvaluation['items'] ?? null)
    ? $sbuEvaluation['items']
    : [];
$personnelItems = is_array($personnelEvaluation['items'] ?? null)
    ? $personnelEvaluation['items']
    : [];
$opportunityIndicator = isset($executiveEvaluation['score'])
    && is_numeric($executiveEvaluation['score'])
    ? max(0, min(100, (float) $executiveEvaluation['score']))
    : null;
$opportunityLabel = $opportunityIndicator === null
    ? 'Belum dapat dihitung'
    : ($opportunityIndicator >= 85
        ? 'Kesiapan inti sangat baik'
        : ($opportunityIndicator >= 70
            ? 'Kesiapan inti cukup baik'
            : ($opportunityIndicator >= 50
                ? 'Perlu peningkatan'
                : 'Kesiapan inti masih rendah')));

$statusClass = static function ($status): string {
    $normalized = strtolower(trim((string) $status));
    if ($normalized === 'terpenuhi') {
        return 'background:#dcfce7;color:#166534;';
    }
    if ($normalized === 'tidak terpenuhi' || $normalized === 'ada kekurangan') {
        return 'background:#fee2e2;color:#991b1b;';
    }
    if ($normalized === 'tidak wajib' || $normalized === 'kondisional') {
        return 'background:#e2e8f0;color:#475569;';
    }
    return 'background:#fef3c7;color:#92400e;';
};
$formatDate = static function ($value): string {
    $value = trim((string) $value);
    if ($value === '' || $value === '0000-00-00') {
        return 'Tidak tersedia';
    }
    $timestamp = strtotime($value);
    return $timestamp ? date('d-m-Y', $timestamp) : $value;
};
$sourceText = static function ($sources): string {
    if (!is_array($sources) || $sources === []) {
        return '';
    }
    $labels = [];
    foreach ($sources as $source) {
        if (!is_array($source)) {
            continue;
        }
        $name = trim((string) (
            $source['nama_dokumen']
            ?? $source['document_name']
            ?? $source['file_name']
            ?? $source['nama_file']
            ?? ''
        ));
        $page = $source['halaman'] ?? $source['page'] ?? $source['page_number'] ?? null;
        if ($name !== '') {
            $labels[] = $name . (is_numeric($page) && (int) $page > 0 ? ' · hlm. ' . (int) $page : '');
        }
    }
    return implode('; ', array_values(array_unique($labels)));
};
$packageIdForKso = (int) ($package['id'] ?? $packageId ?? 0);
$scenarioForKso = trim((string) ($activeScenarioId ?? ''));
$ksoUrl = site_url('kso') . '?' . http_build_query(array_filter([
    'package_id' => $packageIdForKso > 0 ? $packageIdForKso : null,
    'skenario' => $scenarioForKso !== '' ? $scenarioForKso : null,
], static fn ($value) => $value !== null && $value !== ''));
?>

<section class="executive-match-panel" style="margin:16px 0 18px;padding:17px;border:1px solid #dbe5ef;border-radius:15px;background:#fff;">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:14px;flex-wrap:wrap;margin-bottom:14px;">
        <div>
            <h5 style="margin:0 0 5px;color:#173b63;font-size:15px;font-weight:850;">Analisa Kesesuaian Tender</h5>
            <p style="margin:0;color:#64748b;font-size:11px;line-height:1.6;">Perbandingan persyaratan resmi hasil ekstraksi dokumen tender dengan data Profil Perusahaan.</p>
        </div>
        <?php if ($packageIdForKso > 0): ?>
            <a href="<?= esc($ksoUrl); ?>" style="display:inline-flex;align-items:center;gap:7px;padding:10px 15px;border-radius:9px;background:#0f766e;color:#fff;text-decoration:none;font-size:12px;font-weight:800;white-space:nowrap;">
                <i class="fas fa-handshake"></i> Cari Mitra KSO
            </a>
        <?php else: ?>
            <button type="button" disabled style="padding:10px 15px;border:0;border-radius:9px;background:#cbd5e1;color:#64748b;font-size:12px;font-weight:800;">Pilih Paket untuk KSO</button>
        <?php endif; ?>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px;margin-bottom:16px;">
        <div style="padding:14px;border:1px solid #dbeafe;border-radius:12px;background:#f8fbff;">
            <div style="font-size:10px;font-weight:850;letter-spacing:.07em;text-transform:uppercase;color:#456487;">Estimasi Peluang Tender</div>
            <div style="margin:5px 0 2px;font-size:30px;line-height:1.1;font-weight:900;color:#173f70;">
                <?= $opportunityIndicator !== null ? esc(number_format($opportunityIndicator, 1, ',', '.') . '%') : '—'; ?>
            </div>
            <div style="font-size:11px;font-weight:750;color:#475569;"><?= esc($opportunityLabel); ?></div>
            <p style="margin:7px 0 0;font-size:10px;line-height:1.55;color:#64748b;">Indikator kesiapan persyaratan inti (SBU, pengalaman, dan tenaga ahli), bukan probabilitas statistik atau jaminan memenangkan tender. Nilai hanya tampil jika komponen inti dapat dievaluasi lengkap.</p>
        </div>
        <div style="padding:14px;border:1px solid #dbeafe;border-radius:12px;background:#f8fbff;">
            <div style="font-size:10px;font-weight:850;letter-spacing:.07em;text-transform:uppercase;color:#456487;">Kesesuaian SBU</div>
            <div style="margin:5px 0 2px;font-size:25px;font-weight:900;color:#173f70;"><?= (int) ($sbuEvaluation['fulfilled'] ?? 0); ?> / <?= (int) ($sbuEvaluation['total'] ?? 0); ?></div>
            <div style="font-size:11px;color:#64748b;">Persyaratan wajib terpenuhi</div>
            <div style="margin-top:7px;font-size:11px;font-weight:750;color:#334155;"><?= esc($sbuEvaluation['status'] ?? 'Belum Dapat Dinilai'); ?></div>
        </div>
        <div style="padding:14px;border:1px solid #dbeafe;border-radius:12px;background:#f8fbff;">
            <div style="font-size:10px;font-weight:850;letter-spacing:.07em;text-transform:uppercase;color:#456487;">Kesesuaian Tenaga Ahli</div>
            <div style="margin:5px 0 2px;font-size:25px;font-weight:900;color:#173f70;"><?= (int) ($personnelEvaluation['fulfilled'] ?? 0); ?> / <?= (int) ($personnelEvaluation['total'] ?? 0); ?></div>
            <div style="font-size:11px;color:#64748b;">Persyaratan wajib terpenuhi</div>
            <div style="margin-top:7px;font-size:11px;font-weight:750;color:#334155;"><?= esc($personnelEvaluation['status'] ?? 'Belum Dapat Dinilai'); ?></div>
        </div>
    </div>

    <div style="margin-top:14px;">
        <h6 style="margin:0 0 9px;color:#173b63;font-size:13px;font-weight:850;">1. Pencocokan SBU Tender dengan Profil Perusahaan</h6>
        <?php if ($sbuItems !== []): ?>
            <div style="overflow-x:auto;">
                <table style="width:100%;min-width:760px;border-collapse:collapse;font-size:11px;">
                    <thead><tr style="background:#f1f5f9;color:#334155;">
                        <th style="padding:9px;text-align:left;">SBU yang Disyaratkan</th>
                        <th style="padding:9px;text-align:left;">Kualifikasi Tender</th>
                        <th style="padding:9px;text-align:left;">SBU Profil Perusahaan</th>
                        <th style="padding:9px;text-align:left;">Masa Berlaku</th>
                        <th style="padding:9px;text-align:left;">Hasil</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($sbuItems as $item): ?>
                        <?php
                            $companySbu = is_array($item['company_sbu'] ?? null) ? $item['company_sbu'] : [];
                            $itemStatus = (string) ($item['status'] ?? 'Perlu Verifikasi');
                            $itemCode = (string) ($item['code'] ?? $item['name'] ?? 'Persyaratan SBU');
                            $requiredQualification = (string) ($item['required_qualification'] ?? 'Tidak disebutkan');
                        ?>
                        <tr style="border-bottom:1px solid #e2e8f0;vertical-align:top;">
                            <td style="padding:9px;"><strong><?= esc($itemCode); ?></strong></td>
                            <td style="padding:9px;"><?= esc($requiredQualification); ?></td>
                            <td style="padding:9px;">
                                <?php if ($companySbu !== []): ?>
                                    <strong><?= esc($companySbu['sbu_code'] ?? '-'); ?></strong>
                                    <div style="color:#64748b;margin-top:3px;">Kualifikasi <?= esc($companySbu['qualification'] ?? '-'); ?></div>
                
            </div>
            <?php else: ?>
                <section class="tender-result-panel" style="margin:18px 0;padding:28px 20px;border:1px dashed #cbd5e1;border-radius:14px;background:#f8fafc;text-align:center;">
                    <div style="font-size:28px;color:#94a3b8;margin-bottom:8px;"><i class="fas fa-chart-column"></i></div>
                    <h3 style="margin:0 0 7px;color:#334155;font-size:17px;">Pencocokan Kesiapan Perusahaan Belum Tersedia</h3>
                    <p style="margin:0;color:#64748b;font-size:12px;line-height:1.7;">Hasil identifikasi dokumen ditampilkan berdasarkan ekstraksi PDF. Pencocokan kesiapan perusahaan akan tersedia setelah proses evaluasi kesiapan diaktifkan; hasil ekstraksi tidak perlu dijalankan ulang.</p>
                </section>
            <?php endif; ?>

        </main>

<div class="mobile-menu-overlay" id="mobileMenuOverlay" hidden></div>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const tabAnalisis = document.getElementById('siproTabAnalisis');
    const tabHasil = document.getElementById('siproTabHasil');
    const paneAnalisis = document.getElementById('siproPaneAnalisis');
    const paneHasil = document.getElementById('siproPaneHasil');
    if (tabAnalisis && tabHasil && paneAnalisis && paneHasil) {
        function activateAnalysisTab(showResult) {
            tabAnalisis.setAttribute('aria-selected', showResult ? 'false' : 'true');
            tabHasil.setAttribute('aria-selected', showResult ? 'true' : 'false');
            paneAnalisis.hidden = showResult;
            paneHasil.hidden = !showResult;
        }
        tabAnalisis.addEventListener('click', function () { activateAnalysisTab(false); });
        tabHasil.addEventListener('click', function () { activateAnalysisTab(true); });
        [tabAnalisis, tabHasil].forEach(function (tab) {
            tab.addEventListener('keydown', function (event) {
                if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
                    event.preventDefault();
                    const next = tab === tabAnalisis ? tabHasil : tabAnalisis;
                    next.focus();
                    next.click();
                }
            });
        });
    }
});
document.addEventListener('DOMContentLoaded', function () {
    const successMessage = <?= json_encode(session()->getFlashdata('success') ?: '') ?>;
    const errorMessage = <?= json_encode(session()->getFlashdata('error') ?: '') ?>;
    if (successMessage && typeof Swal !== 'undefined') {
        Swal.fire({ icon: 'success', title: 'Berhasil', text: successMessage, confirmButtonText: 'OK' });
    } else if (errorMessage && typeof Swal !== 'undefined') {
        Swal.fire({ icon: 'error', title: 'Gagal', text: errorMessage, confirmButtonText: 'OK' });
    }

    const generateForm = document.getElementById('generateAiSuggestionsForm');
    const generateButton = document.getElementById('generateAiSuggestionsButton');
    if (generateForm && generateButton) {
        generateForm.addEventListener('submit', function () {
            generateButton.disabled = true;
            generateButton.textContent = 'Memproses generate...';
        });
    }
});
</script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Simpan checklist administrasi via AJAX: halaman tidak direload.
    // Hanya baris checklist yang berhasil disimpan yang diganti dari HTML terbaru.
    document.addEventListener('submit', async function (event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.action.includes('save-admin-checklist-verification')) {
            return;
        }

        event.preventDefault();
        if (form.dataset.saving === '1') return;

        const row = form.closest('tr[data-admin-checklist-row]');
        const itemKey = form.querySelector('input[name="item_key"]')?.value || row?.dataset.adminChecklistRow;
        const button = form.querySelector('.verification-save');
        if (!row || !itemKey || !button) {
            console.error('Baris checklist atau tombol simpan tidak ditemukan.');
            return;
        }

        const originalButtonHtml = button.innerHTML;
        const detailsStates = Array.from(row.querySelectorAll('details')).map(function (details) { return details.open; });
        form.dataset.saving = '1';
        button.disabled = true;
        button.classList.add('is-loading');
        button.innerHTML = '<span class="save-spinner" aria-hidden="true"></span>Menyimpan...';

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });

            if (!response.ok) throw new Error('Server mengembalikan HTTP ' + response.status);

            const result = await response.json();
            if (!result || result.success !== true) {
                throw new Error(result?.message || 'Server tidak mengonfirmasi penyimpanan checklist.');
            }

            // Perbarui hanya elemen pada baris yang sedang disimpan.
            const statusBadge = row.querySelector('.admin-checklist-current-status');
            if (statusBadge) {
                statusBadge.textContent = result.status || form.querySelector('[name="status"]')?.value || '';
                statusBadge.classList.remove('badge-success', 'badge-warning', 'badge-danger');
                const savedStatus = statusBadge.textContent.trim();
                statusBadge.classList.add(savedStatus === 'Terverifikasi' ? 'badge-success' : (savedStatus === 'Perlu Perbaikan' ? 'badge-danger' : 'badge-warning'));
            }

            let verifiedAt = row.querySelector('.admin-checklist-verified-at');
            if (result.verifiedAt) {
                if (!verifiedAt) {
                    verifiedAt = document.createElement('div');
                    verifiedAt.className = 'admin-checklist-verified-at';
                    verifiedAt.style.cssText = 'font-size:12px;color:#64748b;margin-bottom:8px;';
                    statusBadge?.parentElement?.after(verifiedAt);
                }
                verifiedAt.textContent = 'Diverifikasi: ' + result.verifiedAt;
            } else if (verifiedAt) {
                verifiedAt.remove();
            }

            const history = row.querySelector('.admin-checklist-history');
            if (history) {
                const list = history.querySelector('.admin-checklist-history-list');
                const count = history.querySelector('.admin-checklist-history-count');
                const entry = document.createElement('div');
                entry.style.cssText = 'padding:8px 0;border-top:1px solid #e2e8f0;font-size:12px;';
                const date = document.createElement('div');
                date.style.color = '#64748b';
                date.textContent = result.changedAt || '';
                const transition = document.createElement('div');
                const before = document.createElement('strong');
                before.textContent = result.previousStatus || 'Belum ada status';
                const after = document.createElement('strong');
                after.textContent = result.status || '';
                transition.append(before, document.createTextNode(' → '), after);
                entry.append(date, transition);
                if (result.notes) {
                    const note = document.createElement('div');
                    note.style.cssText = 'white-space:pre-line;color:#475569;margin-top:3px;';
                    note.textContent = result.notes;
                    entry.append(note);
                }
                list?.prepend(entry);
                const nextCount = Number(count?.textContent || 0) + 1;
                if (count) count.textContent = String(nextCount);
                history.hidden = false;
            }

            // CodeIgniter dapat merotasi token CSRF setelah setiap POST.
            // Sinkronkan token baru ke SEMUA form pada halaman, bukan hanya
            // form yang baru disimpan, agar penyimpanan item berikutnya tidak 403.
            if (result.csrfHash) {
                const csrfName = <?= json_encode(csrf_token()) ?>;
                document.querySelectorAll('input[type="hidden"]').forEach(function (csrfInput) {
                    if (csrfInput.name === csrfName) {
                        csrfInput.value = result.csrfHash;
                    }
                });
            }

            button.disabled = false;
            button.classList.remove('is-loading');
            button.innerHTML = originalButtonHtml;

            if (typeof Swal !== 'undefined') {
                Swal.fire({ icon: 'success', title: 'Berhasil', text: result.message || 'Verifikasi checklist administrasi berhasil disimpan.', timer: 1600, showConfirmButton: false });
            }
        } catch (error) {
            console.error('Gagal menyimpan verifikasi checklist:', error);
            button.disabled = false;
            button.classList.remove('is-loading');
            button.innerHTML = originalButtonHtml;
            if (typeof Swal !== 'undefined') {
                Swal.fire({ icon: 'error', title: 'Gagal', text: error.message || 'Verifikasi gagal disimpan.' });
            } else {
                alert(error.message || 'Verifikasi gagal disimpan.');
            }
        } finally {
            form.dataset.saving = '0';
        }
    });

    function initializeVisualStatusSelect2() {
        if (
            typeof window.jQuery === 'undefined' ||
            typeof window.jQuery.fn.select2 !== 'function'
        ) {
            console.error('Select2 belum dimuat. Periksa jQuery dan library Select2.');
            return;
        }

        jQuery('.js-visual-status-select').each(function () {
            const select = jQuery(this);

            if (select.hasClass('select2-hidden-accessible')) {
                return;
            }

            select.select2({
                width: '100%',
                minimumResultsForSearch: Infinity,
                placeholder: 'Pilih status visual',
                allowClear: false
            });
        });

        console.log(
            'Select2 Status Visual berhasil diinisialisasi:',
            jQuery('.js-visual-status-select').length,
            'elemen'
        );
    }

    initializeVisualStatusSelect2();

    /**
     * Select2 untuk status setiap item checklist administrasi internal.
     * Inisialisasi dilakukan ketika <details> dibuka agar lebar dropdown
     * terukur dengan benar dan tidak terinisialisasi dalam kondisi tersembunyi.
     */
    function initializeAdminChecklistStatusSelect2(root) {
        if (
            typeof window.jQuery === 'undefined' ||
            typeof window.jQuery.fn.select2 !== 'function'
        ) {
            console.error('Select2 Checklist Administrasi belum dimuat.');
            return;
        }

        const scope = root ? jQuery(root) : jQuery(document);
        scope.find('.admin-checklist-status-select2').addBack('.admin-checklist-status-select2').each(function () {
            const select = jQuery(this);

            if (select.hasClass('select2-hidden-accessible')) {
                return;
            }

            select.select2({
                width: '100%',
                minimumResultsForSearch: Infinity,
                placeholder: 'Pilih status pemeriksaan',
                allowClear: false
            });
        });
    }

    document.querySelectorAll('details').forEach(function (detailsElement) {
        detailsElement.addEventListener('toggle', function () {
            if (detailsElement.open) {
                initializeAdminChecklistStatusSelect2(detailsElement);
            }
        });

        if (detailsElement.open) {
            initializeAdminChecklistStatusSelect2(detailsElement);
        }
    });

    const sidebar = document.getElementById('sidebar');
    const menuBtn = document.getElementById('mobileMenuBtn');
    const overlay = document.getElementById('mobileMenuOverlay');

    if (sidebar && menuBtn && overlay) {
        function openMenu() {
            sidebar.classList.add('is-open');
            overlay.hidden = false;
            menuBtn.setAttribute('aria-expanded', 'true');
        }

        function closeMenu() {
            sidebar.classList.remove('is-open');
            overlay.hidden = true;
            menuBtn.setAttribute('aria-expanded', 'false');
        }

        menuBtn.addEventListener('click', function () {
            if (sidebar.classList.contains('is-open')) {
                closeMenu();
            } else {
                openMenu();
            }
        });

        overlay.addEventListener('click', closeMenu);

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeMenu();
            }
        });

        window.addEventListener('resize', function () {
            if (window.innerWidth > 650) {
                closeMenu();
            }
        });
    }

    const tenderFileInput = document.getElementById('tenderDocument');
    const selectedTenderFile = document.getElementById('selectedTenderFile');
    const tenderUploadForm = document.getElementById('tenderUploadForm');
    const tenderUploadButton = document.getElementById('tenderUploadButton');
    const categoryContainer = document.getElementById('tenderDocumentCategories');

    const documentCategoryOptions = <?= json_encode(
        $documentCategories ?? [],
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    ) ?>;

    if (tenderFileInput && selectedTenderFile && categoryContainer) {
        tenderFileInput.addEventListener('change', function () {
            const files = Array.from(this.files);

            categoryContainer.innerHTML = '';

            if (files.length === 0) {
                selectedTenderFile.textContent = 'Belum ada dokumen dipilih.';
                return;
            }

            selectedTenderFile.textContent = files.length + ' dokumen dipilih.';

            files.forEach(function (file, index) {
                const wrapper = document.createElement('div');

                wrapper.style.cssText = `
                    padding:13px;
                    margin-bottom:10px;
                    background:#f8fafc;
                    border:1px solid #e2e8f0;
                    border-radius:9px;
                `;

                const fileName = document.createElement('div');
                fileName.textContent = (index + 1) + '. ' + file.name;
                fileName.style.cssText = `
                    font-size:13px;
                    font-weight:600;
                    color:#334155;
                    margin-bottom:8px;
                    overflow-wrap:anywhere;
                `;

                const label = document.createElement('label');
                label.textContent = 'Kategori Dokumen';
                label.style.cssText = `
                    display:block;
                    font-size:12px;
                    font-weight:600;
                    color:#475569;
                    margin-bottom:5px;
                `;

                const select = document.createElement('select');
                select.className = 'tender-document-category-select2';
                select.name = 'document_categories[' + index + ']';
                select.required = true;
                select.style.cssText = `
                    width:100%;
                    padding:10px;
                    border:1px solid #cbd5e1;
                    border-radius:7px;
                    background:#fff;
                    font-size:13px;
                `;

                const placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = 'Pilih kategori dokumen';
                placeholder.selected = true;
                placeholder.disabled = true;
                select.appendChild(placeholder);

                Object.keys(documentCategoryOptions).forEach(function (key) {
                    const option = document.createElement('option');
                    option.value = key;
                    option.textContent = documentCategoryOptions[key];
                    select.appendChild(option);
                });

                wrapper.appendChild(fileName);
                wrapper.appendChild(label);
                wrapper.appendChild(select);
                categoryContainer.appendChild(wrapper);

                if (window.jQuery && typeof window.jQuery.fn.select2 === 'function') {
                    window.jQuery(select).select2({
                        width: '100%',
                        placeholder: 'Pilih kategori dokumen',
                        minimumResultsForSearch: 6,
                        dropdownParent: window.jQuery(wrapper)
                    });
                }
            });
        });
    }

    if (tenderUploadForm && tenderUploadButton) {
        tenderUploadForm.addEventListener('submit', function (event) {
            if (!tenderFileInput || tenderFileInput.files.length === 0) {
                event.preventDefault();
                showError('Silakan pilih minimal satu dokumen PDF.');
                return;
            }

            const files = Array.from(tenderFileInput.files);
            const categorySelects = Array.from(categoryContainer.querySelectorAll('select[name^="document_categories["]'));
            if (categorySelects.length !== files.length || categorySelects.some(function (select) { return !select.value; })) {
                event.preventDefault();
                showError('Pilih kategori untuk setiap dokumen yang diunggah.');
                return;
            }

            const invalidFile = files.find(function (file) {
                return (
                    file.size > 20 * 1024 * 1024 ||
                    !file.name.toLowerCase().endsWith('.pdf')
                );
            });

            if (invalidFile) {
                event.preventDefault();
                showError(
                    'Periksa kembali dokumen. Setiap file harus PDF dan maksimal 20 MB.'
                );
                return;
            }

            tenderUploadButton.disabled = true;
            tenderUploadButton.textContent =
                'Mengunggah dan Menganalisis ' + files.length + ' Dokumen...';
        });
    }

    const csrfName = <?= json_encode(csrf_token()) ?>;

    function showSuccess(message) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'success',
                title: 'Berhasil Disimpan',
                text: message,
                timer: 1800,
                showConfirmButton: false
            });
        } else {
            alert(message);
        }
    }

    function showError(message) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'error',
                title: 'Gagal Menyimpan',
                text: message
            });
        } else {
            alert(message);
        }
    }

    function updateCsrfToken(newHash) {
        if (!newHash) {
            return;
        }

        document.querySelectorAll('input[type="hidden"]').forEach(function (input) {
            if (input.name === csrfName) {
                input.value = newHash;
            }
        });
    }

    function updateVisualStatus(form, status, note) {
        const statusTargetId = form.dataset.statusTarget;
        const noteTargetId = form.dataset.noteTarget;
        const statusElement = document.querySelector(statusTargetId);
        const noteElement = document.querySelector(noteTargetId);

        if (statusElement) {
            statusElement.textContent = status;
            statusElement.className = 'badge visual-status-label';

            if (status === 'Aktif') {
                statusElement.classList.add('badge-success');
            } else if (status === 'Dicoret') {
                statusElement.classList.add('badge-danger');
            } else {
                statusElement.classList.add('badge-warning');
            }
        }

        if (noteElement) {
            if (noteElement.tagName === 'TEXTAREA' || noteElement.tagName === 'INPUT') {
                noteElement.value = note;
            } else {
                noteElement.textContent = note;
                noteElement.style.display = note.trim() === '' ? 'none' : 'block';
            }
        }
    }

    document.querySelectorAll('[data-visual-verification-form]').forEach(function (form) {
        form.addEventListener('submit', async function (event) {
            event.preventDefault();

            const submitButton = form.querySelector('button[type="submit"]');

            if (!submitButton || submitButton.disabled) {
                return;
            }

            const originalButtonText = submitButton.textContent.trim();

            submitButton.disabled = true;
            submitButton.textContent = 'Menyimpan...';

            try {
                const formData = new FormData(form);

                const response = await fetch(form.action, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    }
                });

                let result;

                try {
                    result = await response.json();
                } catch (jsonError) {
                    throw new Error(
                        'Respons server tidak dapat dibaca. Periksa log aplikasi.'
                    );
                }

                if (result.csrfHash) {
                    updateCsrfToken(result.csrfHash);
                }

                if (!response.ok || !result.success) {
                    throw new Error(
                        result.message || 'Verifikasi gagal disimpan.'
                    );
                }

                const status = form.querySelector('[name="status_visual"]').value;
                const note = form.querySelector('[name="catatan_visual"]').value;

                updateVisualStatus(form, status, note);

                const detailsPanel = form.closest('details');

                if (detailsPanel) {
                    detailsPanel.open = false;
                }

                showSuccess(result.message);
            } catch (error) {
                showError(
                    error.message ||
                    'Terjadi kesalahan saat menyimpan verifikasi.'
                );
            } finally {
                submitButton.disabled = false;
                submitButton.textContent = originalButtonText;
            }
        });
    });
});

document.addEventListener('DOMContentLoaded', function () {
    const reprocessForm = document.getElementById('reprocessPersonnelForm');
    const scrollKey = 'sipro_reprocess_scroll';
    const pendingKey = 'sipro_reprocess_pending';
    const savedScroll = sessionStorage.getItem(scrollKey);

    if (savedScroll !== null) {
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                window.scrollTo({
                    top: parseInt(savedScroll, 10) || 0,
                    behavior: 'instant'
                });

                sessionStorage.removeItem(scrollKey);
            });
        });
    }

    if (sessionStorage.getItem(pendingKey) === '1') {
        sessionStorage.removeItem(pendingKey);
    }

    if (!reprocessForm) {
        return;
    }

    reprocessForm.addEventListener('submit', function (event) {
        event.preventDefault();

        if (typeof Swal === 'undefined') {
            alert('SweetAlert belum tersedia. Silakan periksa koneksi atau pemuatan library.');
            return;
        }

        Swal.fire({
            title: 'Ekstraksi Ulang?',
            text: 'Sistem akan mengekstrak ulang data tenaga ahli dan peralatan dari PDF yang tersimpan. Proses ini tidak mengunggah ulang dokumen.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Ya, Proses',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#0d9488',
            cancelButtonColor: '#64748b',
            reverseButtons: true
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            sessionStorage.setItem(scrollKey, String(window.scrollY));
            sessionStorage.setItem(pendingKey, '1');

            Swal.fire({
                title: 'Sedang Mengekstrak...',
                html: 'Mohon tunggu. Sistem sedang membaca ulang data tenaga ahli dan peralatan.',
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                didOpen: function () {
                    Swal.showLoading();
                }
            });

            reprocessForm.submit();
        });
    });
});





document.addEventListener('DOMContentLoaded', function () {
    const historyDetails = document.querySelector(
        '.tender-document-history'
    );

    if (!historyDetails) {
        return;
    }

    const storageKey = 'sipro_tender_document_history_open';
    const params = new URLSearchParams(window.location.search);

    // Halaman awal tanpa parameter: selalu tutup daftar.
    if (
        !params.has('document_page') &&
        !params.has('document_id')
    ) {
        historyDetails.open = false;
        sessionStorage.setItem(storageKey, '0');
    } else {
        // Pulihkan status daftar untuk pagination.
        historyDetails.open =
            sessionStorage.getItem(storageKey) === '1';
    }

    // Simpan perubahan status buka/tutup.
    historyDetails.addEventListener('toggle', function () {
        sessionStorage.setItem(
            storageKey,
            historyDetails.open ? '1' : '0'
        );
    });

    // Pagination mempertahankan daftar terbuka.
    historyDetails.querySelectorAll('a').forEach(function (link) {
        link.addEventListener('click', function () {
            const url = new URL(link.href, window.location.origin);

            if (url.searchParams.has('document_id')) {
                sessionStorage.setItem(storageKey, '0');
            } else {
                sessionStorage.setItem(storageKey, '1');
            }
        });
    });
});




</script>

</body>
</html>


