<?php
session_start();
require_once __DIR__ . '/db_salam.php';
require_once __DIR__ . '/salam_bootstrap.php';
require_once __DIR__ . '/pelanggan_detail_helper.php';
salamRequireLogin();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
$isSuperAdminSalam = salamIsSuperAdmin();
if ($isSuperAdminSalam && empty($_SESSION['csrf_hapus_pelanggan'])) {
    $_SESSION['csrf_hapus_pelanggan'] = bin2hex(random_bytes(32));
}
$isAdminSemuaWilayahSalam = salamIsAdminSemuaWilayah();
$isAdminWilayahSalam = !$isSuperAdminSalam
    && !$isAdminSemuaWilayahSalam
    && strtolower((string) ($_SESSION['role'] ?? '')) === 'admin';
$canAccessAnalitikSalam = $isSuperAdminSalam || $isAdminSemuaWilayahSalam || $isAdminWilayahSalam;
$canAccessAllWilayah = salamCanAccessAllWilayah();
$dashboardWilayah = 'SAMIRAN';
$alamatWilayahResmi = salamDaftarWilayahAkses($koneksi);
$detailAlamatTersedia = salamTableHasColumn($koneksi, 'detail_alamat');

date_default_timezone_set('Asia/Jakarta');
$dashboardCurrentMonth = date('m');
$dashboardCurrentYear = (int) date('Y');

$dashboardBulanOptions = [
    '01'=>'Januari','02'=>'Februari','03'=>'Maret','04'=>'April','05'=>'Mei','06'=>'Juni',
    '07'=>'Juli','08'=>'Agustus','09'=>'September','10'=>'Oktober','11'=>'November','12'=>'Desember'
];
$dashboardCurrentYear = (int) date('Y');
$dashboardMinYear = $dashboardCurrentYear - 3;
$dashboardMaxYear = $dashboardCurrentYear + 1;
$yearRangeResult = $koneksi->query("SELECT MIN(y) min_year, MAX(y) max_year FROM (
    SELECT YEAR(waktu) y FROM pelanggan_salam WHERE waktu IS NOT NULL
    UNION ALL
    SELECT YEAR(periode) y FROM tagihan_salam WHERE periode IS NOT NULL
) z");
if ($yearRangeResult instanceof mysqli_result) {
    $yr = $yearRangeResult->fetch_assoc();
    if (!empty($yr['min_year'])) $dashboardMinYear = min($dashboardMinYear, (int)$yr['min_year']);
    if (!empty($yr['max_year'])) $dashboardMaxYear = max($dashboardMaxYear, (int)$yr['max_year']);
}
$dashboardYearOptions = range($dashboardMaxYear, $dashboardMinYear);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Billing <?= htmlspecialchars($dashboardWilayah); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" href="logo_cleon.png" type="image/png">
    <link rel="shortcut icon" href="logo_cleon.png" type="image/png">
    <link rel="apple-touch-icon" sizes="180x180" href="logo_cleon.png">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        #biaya-instalasi {
            display: none;
        }

        body.mode-biaya-instalasi {
    overflow: hidden !important;
}

body.mode-biaya-instalasi #table-container,
body.mode-biaya-instalasi #pagination {
    display: none !important;
}

body.mode-biaya-instalasi #biaya-instalasi {
    display: block !important;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100vh;
    overflow-y: auto;
    z-index: 9999;
    margin: 0 !important;
    border-radius: 0 !important;
    padding: 25px;
    background: #f5f7f9;
}
        :root {
            --primary: #3498db;
            --secondary: #2c3e50;
            --success: #27ae60;
            --warning: #f39c12;
            --danger: #e74c3c;
            --light: #f8f9fa;
            --dark: #343a40;
            --gray: #6c757d;
            --light-gray: #e9ecef;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f5f7f9;
            color: #333;
            line-height: 1.6;
        }
        
        /* Header Styles */
        .header {
            background: linear-gradient(135deg, var(--secondary) 0%, #1a2530 100%);
            color: white;
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .header h1 {
            margin: 0;
            font-size: 24px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .header-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 8px;
            background: rgba(255, 255, 255, 0.1);
            padding: 8px 15px;
            border-radius: 20px;
        }
        
        .logout-btn {
            background-color: var(--danger);
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s ease;
        }
        
        .logout-btn:hover {
            background-color: #c0392b;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        .report-btn {
            background-color: #8e44ad;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s ease;
        }

        .report-btn:hover {
            background-color: #6d3187;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        .analytics-btn {
            background-color: #d68910;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s ease;
        }
        .analytics-btn:hover {
            background-color: #b9770e;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        .manage-btn {
            background-color: #16a085;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s ease;
        }
        .manage-btn:hover {
            background-color: #117864;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        .monitor-btn {
            background-color: #2980b9;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s ease;
        }
        .monitor-btn:hover {
            background-color: #21618c;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        /* Container Styles */
        .container {
            padding: 30px;
            max-width: 1400px;
            margin: 0 auto;
        }
        
        /* Stats Cards - MODIFIED */
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            gap: 20px;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            cursor: pointer; /* Menandakan bisa diklik */
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 16px rgba(0,0,0,0.1);
        }
        
        /* Style untuk filter yang aktif - BARU */
        .stat-card.active-filter {
            box-shadow: 0 0 0 3px var(--primary), 0 8px 16px rgba(0,0,0,0.1);
            transform: translateY(-5px);
        }
        
        .stat-card .icon {
            font-size: 32px;
            padding: 18px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
        }
        .icon.bg-primary { background: var(--primary); }
        .icon.bg-success { background: var(--success); }
        .icon.bg-danger { background: var(--danger); }
        .icon.bg-active { background: #16a085; }
        .icon.bg-inactive { background: #7f8c8d; }

        .stat-card.static-stat {
            cursor: default;
        }
        
        .stat-card h3 {
            font-size: 28px;
            margin: 0;
            color: var(--secondary);
        }
        
        .stat-card p {
            color: var(--gray);
            font-weight: 500;
            margin: 0;
        }
        
        /* Table Styles - (No major changes) */
        .table-section {
            background: white;
            border-radius: 10px;
            overflow-x: auto;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            margin-bottom: 30px;
        }
        
        .table-header {
            padding: 20px;
            border-bottom: 1px solid var(--light-gray);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .table-header h2 { font-size: 20px; color: var(--secondary); }
        
        .search-box {
            display: flex; align-items: center; background: var(--light); border: 1px solid var(--light-gray);
            padding: 8px 15px; border-radius: 25px; width: 300px;
        }
        
        .search-box input { border: none; background: transparent; padding: 5px; width: 100%; outline: none; }
        
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        
        .modern-table thead th {
            background: var(--primary); /* Diubah menjadi warna biru utama */
            color: white; /* Diubah menjadi warna putih */
            font-weight: 600;
            padding: 14px 18px;
            text-align: left;
            text-transform: uppercase;
            font-size: 13px;
            letter-spacing: .4px;
            /* Ganti border agar serasi dengan background biru */
            border-bottom: 2px solid #2980b9; 
        }
    /* Kolom Dashboard Salam sama seperti dashboard admin lain. */
    .modern-table { min-width: 1560px; table-layout: fixed; }
    .modern-table th:nth-child(1) { width: 3.5%; }  /* No */
    .modern-table th:nth-child(2) { width: 8.5%; }  /* ID Pelanggan */
    .modern-table th:nth-child(3) { width: 12%; }   /* Nama Pelanggan */
    .modern-table th:nth-child(4) { width: 7%; }    /* Alamat */
    .modern-table th.address-detail { width: 11%; }
    .modern-table th.address-detail,
    .modern-table td.address-detail { white-space: normal !important; overflow-wrap: anywhere; }
    .modern-table th:nth-child(6) { width: 8%; }    /* Tanggal Pasang */
    .modern-table th:nth-child(7) { width: 7%; }    /* Status Pelanggan */
    .modern-table th:nth-child(8),
    .modern-table td:nth-child(8) { width: 11%; min-width: 145px; }   /* Paket */
    .modern-table th:nth-child(9) { width: 9%; }    /* Masa Aktif Sampai */
    .modern-table th:nth-child(10) { width: 8%; }    /* Tagihan Bulan */
    .modern-table th:nth-child(11) { width: 8%; }   /* Tagihan */
    .modern-table th:nth-child(12) { width: 11%; }  /* Tunggakan Sebelumnya */
    .modern-table th:nth-child(13) { width: 7%; }   /* Status Bayar */
    .modern-table th:nth-child(14) { width: 16%; min-width: 250px; text-align: center; } /* Aksi */
        .modern-table td { padding: 14px 18px; border-bottom: 1px solid var(--light-gray); vertical-align: middle; color: #333; word-wrap: break-word; }

    /* Paket & Riwayat Status Styling */
    .paket-cell {
        display: flex;
        flex-direction: column;
        gap: 5px;
        align-items: flex-start;
    }
    .paket-name {
        font-weight: 600;
        color: var(--dark, #2c3e50);
        font-size: 13.5px;
        display: inline-block;
        max-width: 100%;
        overflow-wrap: anywhere;
    }
    .paket-badge-wrapper {
        width: max-content;
        max-width: 100%;
    }
    .paket-badge {
        display: inline-block;
        box-sizing: border-box;
        max-width: 100%;
        padding: 3px 6px;
        border-radius: 12px;
        font-size: 11px;
        font-weight: 700;
        line-height: 1.2;
        white-space: normal;
        overflow-wrap: anywhere;
        word-break: normal;
        text-align: center;
        cursor: pointer;
        transition: all 0.2s ease;
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
    }
    .paket-badge:hover {
        transform: translateY(-1px);
        box-shadow: 0 3px 6px rgba(0,0,0,0.15);
    }
    .badge-upgrade {
        background-color: #e8f8f5;
        color: #0e6251;
        border: 1px solid #a3e4d7;
    }
    .badge-upgrade:hover {
        background-color: #27ae60;
        color: #fff;
        border-color: #27ae60;
    }
    .badge-downgrade {
        background-color: #fef5e7;
        color: #935116;
        border: 1px solid #fad7a0;
    }
    .badge-downgrade:hover {
        background-color: #e67e22;
        color: #fff;
        border-color: #e67e22;
    }
    .badge-penyesuaian {
        background-color: #ebf5fb;
        color: #21618c;
        border: 1px solid #aed6f1;
    }
    .badge-penyesuaian:hover {
        background-color: #2980b9;
        color: #fff;
        border-color: #2980b9;
    }
    .badge-diskon {
        background-color: #f4ecf7;
        color: #6c3483;
        border: 1px solid #d2b4de;
    }
    .badge-diskon:hover {
        background-color: #8e44ad;
        color: #fff;
        border-color: #8e44ad;
    }
    .billing-detail-heading {
        display: flex;
        align-items: center;
        justify-content: center;
        flex-wrap: wrap;
        gap: 10px;
        font-size: 18px;
        text-align: center;
    }
    .billing-detail-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        box-sizing: border-box;
        min-height: 30px;
        padding: 6px 12px;
        border: 1px solid transparent;
        border-radius: 999px;
        font-size: 13px;
        line-height: 1;
        font-weight: 700;
        white-space: nowrap;
    }
    .billing-detail-heading-title {
        line-height: 1.2;
    }
    .tagihan-diskon-note {
        display: block;
        font-size: 11px;
        color: #8e44ad;
        font-weight: 600;
        margin-top: 2px;
        white-space: nowrap;
    }
    .paket-selisih {
        font-size: 10px;
        font-weight: 600;
        opacity: 0.9;
    }
        .id-pill { display: inline-block; padding: 6px 10px; background: var(--light-gray); border-radius: 15px; color: var(--secondary); font-weight: 600; font-size: 13px; }
        .name-cell { font-weight: 600; color: var(--dark); }
        .muted { color: var(--gray); font-size: 13px; }
        .badge { display: inline-block; padding: 6px 12px; border-radius: 15px; font-size: 13px; font-weight: 700; color: white; cursor: pointer; transition: transform 0.2s ease, box-shadow 0.2s ease; }
        .badge:hover { transform: translateY(-2px); box-shadow: 0 4px 8px rgba(0,0,0,0.1); }
        .badge-success { background: var(--success); }
        .badge-danger { background: var(--danger); }
    .action-btn { padding: 8px 12px; border: none; border-radius: 6px; cursor: pointer; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; transition: all 140ms ease; color: #fff; text-decoration: none; margin: 6px 4px; }
    .action-btn:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(0,0,0,0.1); }
    .btn-tagihan { background: var(--success); }
    .btn-resi { background: var(--warning); }
    .btn-print { background: #6f42c1; }
    .btn-edit { background: var(--primary); }
    .action-btn.btn-delete { background: var(--danger); color: #fff; }

        /* Pagination & Modal Styles (Unchanged) */
    .pagination { display: flex; justify-content: center; align-items: center; gap: 10px; margin-top: 30px; margin-bottom: 40px; }
        .pagination button { padding: 10px 16px; background-color: white; color: var(--dark); border: 1px solid var(--light-gray); border-radius: 6px; cursor: pointer; transition: all 0.2s ease; }
        .pagination button:hover:not(:disabled) { background-color: var(--primary); color: white; border-color: var(--primary); }
        .pagination button:disabled { opacity: 0.6; cursor: not-allowed; }
        .pagination button.active { background-color: var(--primary); color: white; border-color: var(--primary); }
        #edit-modal { position: fixed; inset: 0; display: flex; align-items: center; justify-content: center; z-index: 2000; pointer-events: none; opacity: 0; transition: opacity 280ms cubic-bezier(.2,.9,.2,1); }
        #edit-modal .backdrop { position: absolute; inset: 0; background: rgba(6,12,24,0.56); backdrop-filter: blur(6px); opacity: 0; transition: opacity 280ms cubic-bezier(.2,.9,.2,1); }
        #edit-modal .modal-box { position: relative; width: 90%; max-width: 900px; height: 80vh; background: #fff; border-radius: 10px; transform: translateY(12px) scale(.98); opacity: 0; transition: transform 320ms cubic-bezier(.2,.9,.2,1), opacity 260ms ease; box-shadow: 0 30px 60px rgba(8,15,30,0.35); overflow: hidden; display: flex; flex-direction: column; }
        #edit-modal.open { pointer-events: auto; opacity: 1; }
        #edit-modal.open .backdrop { opacity: 1; }
        #edit-modal.open .modal-box { transform: translateY(0) scale(1); opacity: 1; }
        .modal-header { display:flex;justify-content:space-between;align-items:center;padding:14px 18px;background:#f7f9fb;border-bottom:1px solid #eef3f6; }
        .modal-title { font-weight:700;color:#222; }
        .modal-close { background:transparent;border-radius:8px;border:none;width:36px;height:36px;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;transition:transform 180ms ease, background 180ms ease; }
        .modal-close:hover { transform: rotate(90deg) scale(1.06); background:#f0f4f8; }
        .modal-iframe { width:100%; flex:1 1 auto; border:0; display:block; }

        .table-actions {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .modern-table td.actions-cell {
            display: flex;
            flex-direction: row;
            justify-content: flex-start;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
            flex-wrap: nowrap;
            overflow: visible;
        }
        .modern-table td.actions-cell .action-row { display: inline-flex; gap: 6px; flex-wrap: nowrap; }

        .btn-create {
            background: var(--primary); /* Warna biru agar serasi dengan tombol Edit */
        }

        /* -- Styles untuk Add Modal (BARU) -- */
    #add-modal {
        position: fixed; 
        inset: 0; 
        display: none; /* Awalnya disembunyikan */
        align-items: center; 
        justify-content: center; 
        z-index: 2000; 
        pointer-events: none; 
        opacity: 0; 
        transition: opacity 280ms cubic-bezier(.2,.9,.2,1);
    }
    #add-modal.open {
        pointer-events: auto; 
        opacity: 1;
    }
    #add-modal .backdrop { 
        position: absolute; 
        inset: 0; 
        background: rgba(6,12,24,0.56); 
        backdrop-filter: blur(6px); 
        opacity: 0; 
        transition: opacity 280ms cubic-bezier(.2,.9,.2,1); 
    }
    #add-modal.open .backdrop { 
        opacity: 1; 
    }
    #add-modal .modal-box {
        position: relative; 
        width: 90%; 
        max-width: 700px; /* Lebar modal bisa disesuaikan */
        max-height: 86vh;
        background: #fff; 
        border-radius: 10px; 
        transform: translateY(12px) scale(.98); 
        opacity: 0; 
        transition: transform 320ms cubic-bezier(.2,.9,.2,1), opacity 260ms ease; 
        box-shadow: 0 30px 60px rgba(8,15,30,0.35); 
        overflow: hidden;
        display: flex;
        flex-direction: column;
    }
    #add-modal .modal-scroll-body {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    overflow-x: hidden;
    padding: 20px;
    }
    #add-modal.open .modal-box { 
        transform: translateY(0) scale(1); 
        opacity: 1; 
    }

    /* SweetAlert harus selalu tampil di atas modal tambah/import pelanggan. */
    .swal2-container {
        z-index: 3000 !important;
    }

    /* Style tambahan untuk form di dalam modal (opsional, tapi disarankan) */
    #add-modal .grid { display: flex; gap: 12px; }
    #add-modal .col { flex: 1; }
    #add-modal label.small { display: block; color: #6c757d; font-size: 13px; margin-bottom: 6px; }
    #add-modal input[type="text"],
    #add-modal input[type="number"],
    #add-modal #add-merek-router {
        width: 100%;
        padding: 10px 12px;
        border-radius: 8px;
        border: 1px solid #e6eef6;
        font-size: 14px;
        box-sizing: border-box;
    }
    #add-modal .note { font-size: 13px; color: #6c757d; margin-top: 12px; }
    #add-modal .actions { display: flex; gap: 10px; justify-content: flex-end; padding-top: 20px; }
    #add-modal .btn { padding: 10px 14px; border-radius: 8px; border: 0; cursor: pointer; font-weight: 600; }
    #add-modal .btn-primary { background: linear-gradient(90deg, #3498db, #2980b9); color: #fff; }
    #add-modal .btn-muted { background: #f1f5f9; color: #213; }

    /* -- Styles untuk Modal Pesan (khusus Salam) -- */
    #message-modal {
        position: fixed; 
        inset: 0; 
        display: none;
        align-items: center; 
        justify-content: center; 
        z-index: 2000; 
        pointer-events: none; 
        opacity: 0; 
        transition: opacity 280ms cubic-bezier(.2,.9,.2,1);
    }
    #message-modal.open {
        pointer-events: auto; 
        opacity: 1;
    }
    #message-modal .backdrop { 
        position: absolute; 
        inset: 0; 
        background: rgba(6,12,24,0.56); 
        backdrop-filter: blur(6px); 
        opacity: 0; 
        transition: opacity 280ms cubic-bezier(.2,.9,.2,1); 
    }
    #message-modal.open .backdrop { 
        opacity: 1; 
    }
    #message-modal .modal-box {
        position: relative; 
        width: 90%; 
        max-width: 700px;
        max-height: 90vh;
        background: #fff; 
        border-radius: 10px; 
        transform: translateY(12px) scale(.98); 
        opacity: 0; 
        transition: transform 320ms cubic-bezier(.2,.9,.2,1), opacity 260ms ease; 
        box-shadow: 0 30px 60px rgba(8,15,30,0.35); 
        overflow: hidden;
        display: flex;
        flex-direction: column;
    }
    #message-modal.open .modal-box { 
        transform: translateY(0) scale(1); 
        opacity: 1; 
    }
    #message-content {
        background: #f5f5f5;
        padding: 15px;
        border-radius: 8px;
        margin-bottom: 15px;
        font-family: monospace;
        white-space: pre-wrap;
        word-wrap: break-word;
        line-height: 1.6;
        font-size: 13px;
        max-height: 400px;
        overflow-y: auto;
    }

    /* --- STYLES UNTUK RESPONSIVE --- */
/* Tambahkan kode ini di bagian paling bawah tag <style> Anda */

/* Untuk Tablet & Perangkat Lebih Kecil (di bawah 820px) */
@media (max-width: 820px) {
    .container {
        padding: 20px 15px; /* Kurangi padding di layar kecil */
    }

    .header h1 {
        font-size: 20px; /* Perkecil judul header */
    }

    .table-header {
        flex-direction: column; /* Susun judul dan aksi secara vertikal */
        align-items: flex-start; /* Rata kiri */
        gap: 20px;
    }

    .table-actions {
        width: 100%; /* Lebarkan grup aksi */
        justify-content: space-between;
    }
    
    .search-box {
        flex-grow: 1; /* Biarkan search box memanjang */
    }

    /* --- Mengubah Tabel Menjadi Tampilan "Kartu" --- */
    .modern-table thead {
        display: none; /* Sembunyikan header tabel asli di mobile */
    }

    .modern-table tr {
        display: block; /* Ubah baris menjadi blok */
        margin-bottom: 15px; /* Jarak antar "kartu" */
        border: 1px solid var(--light-gray);
        border-radius: 8px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.04);
    }

    .modern-table td {
        display: block; /* Ubah sel menjadi blok */
        width: 100%;
        padding: 12px 15px;
        padding-left: 45%; /* Sediakan ruang kiri untuk label */
        position: relative;
        text-align: right; /* Rata kanan untuk isi data */
        border-bottom: 1px solid var(--light-gray);
    }

    .modern-table td:last-child {
        border-bottom: none;
    }
    
    /* Membuat label dari header tabel menggunakan pseudo-element ::before */
    .modern-table td::before {
        content: attr(data-label); /* Ini akan mengambil teks dari atribut data-label */
        position: absolute;
        left: 15px;
        width: 40%;
        text-align: left; /* Rata kiri untuk label */
        font-weight: 600;
        color: var(--secondary);
    }

    /* Penyesuaian untuk sel yang kontennya kompleks */
    .modern-table td .id-pill,
    .modern-table td .badge {
        float: right; /* Pastikan elemen ini tetap di kanan */
    }
    .modern-table td .name-cell,
    .modern-table td .muted {
        text-align: right;
    }
    .name-cell { display: block; word-break: break-word; overflow-wrap: anywhere; text-align: left; padding: 6px 0; border-bottom: none; }
    .modern-table td.actions-cell .action-btn {
       margin-bottom: 5px;
    }
    
    /* Membuat form di dalam modal menjadi responsif */
    #add-modal .grid,
    #edit-modal .grid { /* Target grid di kedua modal */
        flex-direction: column;
    }
    }

    /* Untuk Ponsel dengan Layar Sangat Kecil (di bawah 480px) */
    @media (max-width: 480px) {
        .header {
            flex-direction: column;
            gap: 15px;
            padding: 15px;
        }

        .user-info {
            width: 100%;
            justify-content: center;
        }
        
        .table-actions {
            flex-direction: column;
            align-items: stretch;
        }

        .btn-create {
            justify-content: center; /* Tombol tambah jadi rata tengah */
        }

        .modern-table td {
            padding-left: 15px;
            text-align: left; /* Di layar sangat kecil, semua rata kiri */
        }

        .modern-table td::before {
            position: static;
            display: block;
            width: 100%;
            margin-bottom: 5px;
            font-size: 12px;
            color: var(--gray);
        }
        
        .modern-table td .id-pill,
        .modern-table td .badge {
            float: none;
        }
        
        .modern-table td .name-cell,
        .modern-table td .muted {
            text-align: left;
        }
        .name-cell { word-break: break-word; overflow-wrap: anywhere; }
    }
    

        /* =========================================================
           TAMPILAN RAPi SEMUA ADMIN
           Tambahan visual saja: tidak mengubah proses data, login,
           status, sinkronisasi, maupun fungsi tombol yang sudah ada.
           ========================================================= */
        body {
            background: #f4f7fb;
            color: #1f2937;
        }

        .container {
            max-width: 1720px;
            padding: 28px clamp(16px, 3vw, 42px) 42px;
        }

        .header {
            padding: 14px clamp(16px, 3vw, 32px);
        }

        .header h1 {
            font-size: clamp(19px, 2vw, 24px);
        }

        .stats-cards {
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 18px;
            margin-bottom: 28px;
        }

        .stat-card {
            min-height: 112px;
            padding: 20px 22px;
            border: 1px solid #edf1f5;
            border-radius: 14px;
            box-shadow: 0 6px 18px rgba(31, 41, 55, .06);
        }

        .stat-card:hover,
        .stat-card.active-filter {
            transform: translateY(-3px);
        }

        .table-section {
            overflow: hidden;
            border: 1px solid #e8edf3;
            border-radius: 16px;
            box-shadow: 0 8px 22px rgba(31, 41, 55, .07);
            background: #fff;
        }

        .table-header {
            min-height: 84px;
            padding: 18px 22px;
            gap: 14px;
            background: #fff;
        }

        .table-header h2 {
            font-size: 21px;
            letter-spacing: -.2px;
        }

        .table-actions {
            margin-left: auto;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 12px;
            min-width: min(100%, 430px);
        }

        .search-box {
            width: min(330px, 100%);
            min-height: 42px;
            padding: 8px 14px;
            border: 1px solid #dfe7ef;
            background: #f8fafc;
        }

        .search-box:focus-within {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(52, 152, 219, .12);
        }

        .btn-create {
            min-height: 42px;
            padding: 0 15px;
            border-radius: 8px;
            white-space: nowrap;
            box-shadow: 0 5px 12px rgba(52, 152, 219, .18);
        }

        /* Satu area scroll untuk tabel; tombol aksi tidak keluar dari header tabel. */
        #table-container {
            width: 100%;
            overflow-x: auto;
            overflow-y: hidden;
            scrollbar-color: #b8c6d5 #eef3f7;
            scrollbar-width: thin;
        }

        #table-container::-webkit-scrollbar { height: 10px; }
        #table-container::-webkit-scrollbar-track { background: #eef3f7; }
        #table-container::-webkit-scrollbar-thumb {
            background: #b8c6d5;
            border-radius: 999px;
            border: 2px solid #eef3f7;
        }

        .modern-table {
            width: 100%;
            min-width: 1540px;
            table-layout: auto;
            border-collapse: separate;
            border-spacing: 0;
        }

        .modern-table thead th {
            position: sticky;
            top: 0;
            z-index: 1;
            padding: 15px 12px;
            font-size: 11px;
            line-height: 1.35;
            letter-spacing: .35px;
            white-space: nowrap;
            text-align: left;
            background: #3498db;
            border-bottom: 0;
        }

        .modern-table th:nth-child(1),
        .modern-table td:nth-child(1) { width: 54px; min-width: 54px; text-align: center; }

        .modern-table th:nth-child(2),
        .modern-table td:nth-child(2) { width: 130px; min-width: 130px; }

        .modern-table th:nth-child(3),
        .modern-table td:nth-child(3) { width: 175px; min-width: 175px; }

        .modern-table th:last-child,
        .modern-table td:last-child {
            width: 318px;
            min-width: 318px;
            text-align: center;
        }

        .modern-table td {
            padding: 14px 12px;
            font-size: 13px;
            line-height: 1.45;
            vertical-align: middle;
            border-bottom: 1px solid #edf1f5;
            white-space: normal;
            background: #fff;
        }

        .modern-table tbody tr:hover td {
            background: #f8fbff;
        }

        .modern-table tbody tr:last-child td {
            border-bottom: 0;
        }

        .id-pill {
            padding: 6px 9px;
            font-size: 11px;
            border-radius: 999px;
            white-space: nowrap;
        }

        .name-cell {
            font-size: 13px;
            line-height: 1.45;
        }

        .muted {
            font-size: 12px;
            white-space: nowrap;
        }

        .badge {
            min-width: 72px;
            padding: 6px 10px;
            border-radius: 999px;
            font-size: 11px;
            line-height: 1.15;
            text-align: center;
            white-space: nowrap;
        }

        /* Perbaikan utama kolom AKSI: selalu satu baris di dalam tabel. */
        .modern-table td.actions-cell {
            display: table-cell;
            min-width: 318px;
            padding: 10px 12px;
            white-space: nowrap;
            text-align: center;
            overflow: visible;
        }

        .modern-table td.actions-cell .action-row {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            flex-wrap: nowrap;
            width: max-content;
        }

        .action-btn {
            min-height: 34px;
            margin: 0;
            padding: 7px 10px;
            border-radius: 7px;
            font-size: 11px;
            line-height: 1;
            gap: 5px;
            white-space: nowrap;
            box-shadow: none;
        }

        .action-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 5px 12px rgba(31, 41, 55, .14);
        }

        .action-btn.icon-only {
            width: 34px;
            min-width: 34px;
            justify-content: center;
            padding: 0;
        }

        .pagination {
            margin: 22px 0 0;
        }

        @media (max-width: 900px) {
            .container { padding: 18px 14px 30px; }
            .stats-cards { grid-template-columns: 1fr; gap: 12px; }
            .table-header { align-items: stretch; }
            .table-actions {
                width: 100%;
                min-width: 0;
                justify-content: stretch;
                flex-wrap: wrap;
            }
            .search-box { flex: 1 1 220px; }
            .btn-create { flex: 0 0 auto; }
        }

        @media (max-width: 560px) {
            .header { align-items: flex-start; gap: 10px; }
            .header-actions { width: 100%; justify-content: space-between; }
            .table-header h2 { font-size: 18px; }
            .table-actions { gap: 8px; }
            .search-box { flex-basis: 100%; }
            .btn-create { width: 100%; justify-content: center; }
        }


        /* =========================================================
           RAPATKAN TAMPILAN TABEL SALAM
           Perubahan visual saja: tidak mengubah data, tombol,
           database, status, maupun proses dashboard lain.
           ========================================================= */
        .table-section {
            background: transparent !important;
            border: 0 !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            overflow: visible !important;
            margin-bottom: 18px !important;
        }

        .table-header {
            min-height: auto !important;
            padding: 0 0 16px !important;
            background: transparent !important;
            border-bottom: 0 !important;
        }

        #table-container {
            overflow-x: auto !important;
            overflow-y: visible !important;
            padding: 0 0 10px !important;
            background: transparent !important;
            border: 0 !important;
        }

        .modern-table {
            min-width: 1560px !important;
            width: 100% !important;
            table-layout: fixed !important;
            border-collapse: separate !important;
            border-spacing: 0 !important;
        }

        .modern-table thead th {
            padding: 14px 10px !important;
        }

        .modern-table thead th:first-child {
            border-top-left-radius: 8px;
        }

        .modern-table thead th:last-child {
            border-top-right-radius: 8px;
        }

        .modern-table td {
            background: transparent !important;
            padding: 14px 10px !important;
        }

        .modern-table tbody tr:nth-child(even) td {
            background: rgba(255, 255, 255, .28) !important;
        }

        .modern-table tbody tr:hover td {
            background: rgba(255, 255, 255, .68) !important;
        }

        /* Lebar kolom dibuat cukup supaya tombol Hapus tidak terpotong. */
        .modern-table th:nth-child(1),
        .modern-table td:nth-child(1) { width: 44px !important; min-width: 44px !important; }

        .modern-table th:nth-child(2),
        .modern-table td:nth-child(2) { width: 132px !important; min-width: 132px !important; }

        .modern-table th:nth-child(3),
        .modern-table td:nth-child(3) { width: 182px !important; min-width: 182px !important; }

        .modern-table th:last-child,
        .modern-table td:last-child {
            width: 410px !important;
            min-width: 410px !important;
            padding-left: 12px !important;
            padding-right: 18px !important;
            text-align: center !important;
        }

        .modern-table td.actions-cell {
            display: table-cell !important;
            overflow: visible !important;
            white-space: nowrap !important;
        }

        .modern-table td.actions-cell .action-row {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 7px !important;
            width: max-content !important;
            flex-wrap: nowrap !important;
        }

        .modern-table td.actions-cell .action-btn {
            margin: 0 !important;
            flex: 0 0 auto !important;
        }

        .modern-table td.actions-cell .action-btn.icon-only {
            width: 34px !important;
            min-width: 34px !important;
            height: 34px !important;
            padding: 0 !important;
            justify-content: center !important;
        }

    
        /* =========================================================
           RESPONSIVE MOBILE - TABEL TETAP RAPI
           Hanya tampilan layar kecil. Data dan fungsi tidak diubah.
           Pada HP tabel digeser ke samping, tidak diubah menjadi kartu.
           ========================================================= */
        @media (max-width: 820px) {
            .container {
                padding: 16px 12px 28px !important;
            }

            .header {
                padding: 12px 14px !important;
                gap: 10px;
                flex-wrap: wrap;
            }

            .header h1 {
                font-size: 18px !important;
                line-height: 1.3;
            }

            .header-actions {
                margin-left: auto;
                gap: 8px;
            }

            .user-info {
                padding: 7px 10px;
                font-size: 12px;
            }

            .logout-btn {
                padding: 8px 11px;
                font-size: 12px;
            }

            .stats-cards {
                grid-template-columns: 1fr !important;
                gap: 10px;
                margin-bottom: 18px;
            }

            .stat-card {
                min-height: 88px;
                padding: 16px !important;
                gap: 14px !important;
            }

            .stat-card .icon {
                font-size: 24px;
                padding: 12px;
            }

            .stat-card h3 {
                font-size: 24px;
            }

            .table-header {
                padding: 14px 0 !important;
                flex-direction: column !important;
                align-items: stretch !important;
                gap: 12px !important;
            }

            .table-header h2 {
                font-size: 19px !important;
            }

            .table-actions {
                width: 100% !important;
                min-width: 0 !important;
                margin-left: 0 !important;
                display: flex !important;
                align-items: center !important;
                justify-content: stretch !important;
                flex-wrap: nowrap !important;
                gap: 8px !important;
            }

            .search-box {
                width: auto !important;
                min-width: 0 !important;
                flex: 1 1 auto !important;
                min-height: 42px;
            }

            .btn-create {
                flex: 0 0 auto !important;
                min-height: 42px;
                padding: 0 12px !important;
            }

            /* Tabel dipertahankan sebagai tabel, lalu dapat digeser horizontal. */
            #table-container {
                width: 100% !important;
                overflow-x: auto !important;
                overflow-y: hidden !important;
                -webkit-overflow-scrolling: touch;
                scrollbar-width: thin;
                touch-action: pan-x pan-y;
                border-radius: 10px;
            }

            #table-container::-webkit-scrollbar {
                height: 8px;
            }

            .modern-table {
                width: 1280px !important;
                min-width: 1280px !important;
                table-layout: auto !important;
                border-collapse: separate !important;
                border-spacing: 0 !important;
            }

            .modern-table thead {
                display: table-header-group !important;
            }

            .modern-table tbody {
                display: table-row-group !important;
            }

            .modern-table tr {
                display: table-row !important;
                margin: 0 !important;
                border: 0 !important;
                border-radius: 0 !important;
                box-shadow: none !important;
            }

            .modern-table th,
            .modern-table td {
                display: table-cell !important;
                width: auto !important;
                position: static !important;
                text-align: left !important;
                vertical-align: middle !important;
            }

            .modern-table thead th {
                padding: 13px 10px !important;
                font-size: 10px !important;
                white-space: nowrap !important;
            }

            .modern-table thead th:nth-child(11) {
                white-space: normal !important;
                line-height: 1.3 !important;
            }

            .modern-table td {
                padding: 12px 10px !important;
                font-size: 12px !important;
                border-bottom: 1px solid #edf1f5 !important;
                background: #fff !important;
            }

            .modern-table td::before {
                content: none !important;
                display: none !important;
            }

            .modern-table td .id-pill,
            .modern-table td .badge {
                float: none !important;
            }

            .modern-table td .name-cell,
            .modern-table td .muted {
                text-align: left !important;
            }

            .modern-table td.actions-cell {
                display: table-cell !important;
                width: 318px !important;
                min-width: 318px !important;
                padding: 10px !important;
                text-align: center !important;
                white-space: nowrap !important;
            }

            .modern-table td.actions-cell .action-row {
                display: inline-flex !important;
                flex-wrap: nowrap !important;
                align-items: center !important;
                justify-content: center !important;
                gap: 5px !important;
            }

            .action-btn {
                min-height: 34px;
                margin: 0 !important;
                padding: 7px 9px !important;
                font-size: 11px !important;
            }

            .action-btn.icon-only {
                width: 34px !important;
                min-width: 34px !important;
                padding: 0 !important;
            }

            #add-modal .modal-box,
            #edit-modal .modal-box,
            #message-modal .modal-box {
                width: 94% !important;
                max-height: 88vh !important;
            }

            #add-modal .grid,
            #edit-modal .grid {
                flex-direction: column !important;
            }

            .pagination {
                width: 100%;
                overflow-x: auto;
                justify-content: flex-start;
                padding-bottom: 4px;
            }
        }

        @media (max-width: 480px) {
            .header {
                flex-direction: column !important;
                align-items: stretch !important;
            }

            .header-actions {
                width: 100%;
                margin-left: 0;
                justify-content: space-between;
            }

            .table-actions {
                flex-direction: column !important;
                align-items: stretch !important;
            }

            .search-box,
            .btn-create {
                width: 100% !important;
                flex: 1 1 auto !important;
            }

            .btn-create {
                justify-content: center;
            }
        }

    

        /* =========================================================
           RESPONSIVE HP - MODE KARTU
           Hanya aktif pada layar kecil. Tampilan desktop, database,
           tombol, dan logika aplikasi tidak diubah.
           ========================================================= */
        @media (max-width: 820px) {
            .container {
                padding: 16px 12px 28px !important;
            }

            .header {
                padding: 12px 14px !important;
                gap: 10px !important;
                flex-wrap: wrap !important;
            }

            .header h1 {
                font-size: 18px !important;
                line-height: 1.3 !important;
            }

            .header-actions {
                margin-left: auto !important;
                gap: 8px !important;
            }

            .user-info {
                padding: 7px 10px !important;
                font-size: 12px !important;
            }

            .logout-btn {
                padding: 8px 11px !important;
                font-size: 12px !important;
            }

            .stats-cards {
                grid-template-columns: 1fr !important;
                gap: 10px !important;
                margin-bottom: 18px !important;
            }

            .stat-card {
                min-height: 88px !important;
                padding: 16px !important;
                gap: 14px !important;
            }

            .stat-card .icon {
                font-size: 24px !important;
                padding: 12px !important;
            }

            .stat-card h3 {
                font-size: 24px !important;
            }

            .table-header {
                padding: 14px 0 !important;
                flex-direction: column !important;
                align-items: stretch !important;
                gap: 12px !important;
            }

            .table-header h2 {
                font-size: 19px !important;
            }

            .table-actions {
                width: 100% !important;
                min-width: 0 !important;
                margin-left: 0 !important;
                display: flex !important;
                align-items: center !important;
                justify-content: stretch !important;
                flex-wrap: nowrap !important;
                gap: 8px !important;
            }

            .search-box {
                width: auto !important;
                min-width: 0 !important;
                flex: 1 1 auto !important;
                min-height: 42px !important;
            }

            .btn-create {
                flex: 0 0 auto !important;
                min-height: 42px !important;
                padding: 0 12px !important;
            }

            /* Ubah tabel menjadi kartu pelanggan pada HP. */
            #table-container {
                width: 100% !important;
                overflow: visible !important;
                overflow-x: visible !important;
                overflow-y: visible !important;
                padding-bottom: 0 !important;
                border-radius: 0 !important;
                touch-action: auto !important;
            }

            #table-container .modern-table {
                width: 100% !important;
                min-width: 0 !important;
                table-layout: auto !important;
                border-collapse: separate !important;
                border-spacing: 0 !important;
                background: transparent !important;
            }

            #table-container .modern-table thead {
                display: none !important;
            }

            #table-container .modern-table tbody {
                display: block !important;
            }

            #table-container .modern-table tbody tr {
                display: block !important;
                width: 100% !important;
                margin: 0 0 14px !important;
                padding: 0 !important;
                border: 1px solid #e5ebf2 !important;
                border-radius: 10px !important;
                overflow: hidden !important;
                background: #fff !important;
                box-shadow: 0 2px 8px rgba(25, 45, 67, .05) !important;
            }

            #table-container .modern-table tbody td {
                display: grid !important;
                grid-template-columns: minmax(112px, 42%) minmax(0, 1fr) !important;
                align-items: center !important;
                column-gap: 10px !important;
                width: 100% !important;
                min-height: 56px !important;
                padding: 12px 14px !important;
                position: relative !important;
                text-align: right !important;
                vertical-align: middle !important;
                border: 0 !important;
                border-bottom: 1px solid #edf1f5 !important;
                background: transparent !important;
                font-size: 14px !important;
            }

            #table-container .modern-table tbody td:last-child {
                border-bottom: 0 !important;
            }

            #table-container .modern-table tbody td::before {
                content: attr(data-label) !important;
                position: static !important;
                display: block !important;
                width: auto !important;
                margin: 0 !important;
                padding: 0 !important;
                text-align: left !important;
                font-weight: 700 !important;
                color: var(--secondary) !important;
                font-size: 13px !important;
                line-height: 1.35 !important;
            }

            #table-container .modern-table tbody td .id-pill,
            #table-container .modern-table tbody td .badge {
                float: none !important;
                justify-self: end !important;
            }

            #table-container .modern-table tbody td .name-cell,
            #table-container .modern-table tbody td .muted {
                display: block !important;
                max-width: 100% !important;
                text-align: right !important;
                justify-self: end !important;
                word-break: break-word !important;
                overflow-wrap: anywhere !important;
            }

            #table-container .modern-table tbody td.actions-cell {
                display: grid !important;
                grid-template-columns: minmax(112px, 42%) minmax(0, 1fr) !important;
                text-align: right !important;
                width: 100% !important;
                min-width: 0 !important;
            }

            #table-container .modern-table tbody td.actions-cell .action-row {
                display: flex !important;
                width: 100% !important;
                min-width: 0 !important;
                justify-content: flex-end !important;
                align-items: center !important;
                flex-wrap: wrap !important;
                gap: 7px !important;
            }

            #table-container .modern-table tbody td.actions-cell .action-btn {
                margin: 0 !important;
                flex: 0 0 auto !important;
            }

            #table-container .modern-table tbody td.actions-cell .action-btn.icon-only {
                width: 38px !important;
                min-width: 38px !important;
                height: 38px !important;
                padding: 0 !important;
                justify-content: center !important;
            }

            /* Pesan tabel kosong tetap normal, tidak menjadi kartu. */
            #table-container .modern-table tbody td[colspan] {
                display: block !important;
                min-height: 0 !important;
                text-align: center !important;
                padding: 28px 14px !important;
            }

            #table-container .modern-table tbody td[colspan]::before {
                content: none !important;
                display: none !important;
            }
        }

        @media (max-width: 480px) {
            .table-actions {
                align-items: stretch !important;
            }

            .btn-create {
                font-size: 12px !important;
                padding: 0 10px !important;
            }

            #table-container .modern-table tbody td {
                grid-template-columns: minmax(98px, 40%) minmax(0, 1fr) !important;
                padding: 12px 12px !important;
            }

            #table-container .modern-table tbody td.actions-cell .action-row {
                gap: 6px !important;
            }
        }


        /* =========================================================
           PERBAIKAN KHUSUS KOLOM AKSI DESKTOP
           Hanya CSS: tombol Hapus tampil penuh, tabel tetap tanpa
           kotak putih, kolom tetap rapi. Tidak mengubah PHP/JS/data.
           ========================================================= */
        @media (min-width: 1050px) {
            .table-section {
                background: transparent !important;
                border: 0 !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                overflow: visible !important;
            }

            #table-container {
                width: 100% !important;
                overflow: visible !important;
                padding: 0 !important;
                background: transparent !important;
            }

            #table-container .modern-table {
                width: 100% !important;
                min-width: 0 !important;
                max-width: 100% !important;
                table-layout: fixed !important;
                border-collapse: collapse !important;
            }

            #table-container .modern-table th,
            #table-container .modern-table td {
                min-width: 0 !important;
                padding: 11px 7px !important;
                font-size: 12px !important;
                vertical-align: middle !important;
                overflow-wrap: anywhere !important;
            }

            #table-container .modern-table thead th {
                white-space: nowrap !important;
                font-size: 10px !important;
            }

            /* Pembagian kolom untuk dashboard: No, ID, Nama, Status
               Pelanggan, Paket, Masa Aktif, Bulan, Tagihan, Status, Aksi. */
            #table-container .modern-table th:nth-child(1),
            #table-container .modern-table td:nth-child(1) {
                width: 3.5% !important;
                text-align: center !important;
            }

            #table-container .modern-table th:nth-child(2),
            #table-container .modern-table td:nth-child(2) {
                width: 8% !important;
            }

            #table-container .modern-table th:nth-child(3),
            #table-container .modern-table td:nth-child(3) {
                width: 15% !important;
            }

            #table-container .modern-table th:nth-child(4),
            #table-container .modern-table td:nth-child(4) {
                width: 9% !important;
            }

            #table-container .modern-table th:nth-child(6),
            #table-container .modern-table td:nth-child(6) {
                width: 10% !important;
            }

            #table-container .modern-table th:nth-child(7),
            #table-container .modern-table td:nth-child(7) {
                width: 10% !important;
            }

            #table-container .modern-table th:nth-child(8),
            #table-container .modern-table td:nth-child(8) {
                width: 9% !important;
            }

            #table-container .modern-table th:nth-child(9),
            #table-container .modern-table td:nth-child(9) {
                width: 8% !important;
            }

            #table-container .modern-table th:nth-child(10),
            #table-container .modern-table td:nth-child(10) {
                width: 7% !important;
                text-align: center !important;
            }

            /* Kolom Aksi sengaja dilebarkan agar Edit dan Hapus utuh. */
            #table-container .modern-table th:last-child,
            #table-container .modern-table td:last-child {
                width: 20.5% !important;
                min-width: 0 !important;
                padding-left: 4px !important;
                padding-right: 4px !important;
                text-align: center !important;
                overflow: visible !important;
            }

            #table-container .modern-table td.actions-cell {
                display: table-cell !important;
                white-space: nowrap !important;
                overflow: visible !important;
            }

            #table-container .modern-table td.actions-cell .action-row {
                display: inline-flex !important;
                align-items: center !important;
                justify-content: center !important;
                flex-wrap: nowrap !important;
                gap: 3px !important;
                width: auto !important;
                max-width: 100% !important;
            }

            #table-container .modern-table td.actions-cell .action-btn {
                min-height: 32px !important;
                margin: 0 !important;
                padding: 6px 6px !important;
                border-radius: 7px !important;
                font-size: 10px !important;
                line-height: 1 !important;
                white-space: nowrap !important;
                flex: 0 0 auto !important;
            }

            #table-container .modern-table td.actions-cell .action-btn.icon-only {
                width: 30px !important;
                min-width: 30px !important;
                height: 32px !important;
                padding: 0 !important;
                justify-content: center !important;
            }
        }



        /* =========================================================
           PERBAIKAN FINAL KOLOM STATUS DESKTOP
           Hanya CSS: merapatkan jarak kolom Status ke Aksi setelah
           ada kolom Alamat. Tidak mengubah PHP, JS, data, tombol,
           fitur, database, atau alur dashboard.
           ========================================================= */
        @media (min-width: 1050px) {
            #table-container .modern-table {
                width: 100% !important;
                min-width: 0 !important;
                max-width: 100% !important;
                table-layout: fixed !important;
            }

            #table-container .modern-table thead th {
                white-space: normal !important;
                overflow-wrap: normal !important;
                word-break: normal !important;
                line-height: 1.25 !important;
                vertical-align: middle !important;
            }

            #table-container .modern-table tbody td {
                overflow-wrap: break-word !important;
                word-break: normal !important;
            }

            #table-container .modern-table th,
            #table-container .modern-table td {
                padding-left: 5px !important;
                padding-right: 5px !important;
            }

            /* Lebar kolom daftar pelanggan pada desktop. */
            #table-container .modern-table th:nth-child(1),
            #table-container .modern-table td:nth-child(1) { width: 3.0% !important; text-align: center !important; }

            #table-container .modern-table th:nth-child(2),
            #table-container .modern-table td:nth-child(2) { width: 6.0% !important; }

            #table-container .modern-table th:nth-child(3),
            #table-container .modern-table td:nth-child(3) { width: 8.0% !important; }

            #table-container .modern-table th:nth-child(4),
            #table-container .modern-table td:nth-child(4) { width: 7.0% !important; }

            #table-container .modern-table th.address-detail { width: 8% !important; }

            #table-container .modern-table th:nth-child(6),
            #table-container .modern-table td:nth-child(6) { width: 6.0% !important; }

            #table-container .modern-table th:nth-child(7),
            #table-container .modern-table td:nth-child(7) { width: 6.0% !important; text-align: center!important; }

            #table-container .modern-table th:nth-child(8),
            #table-container .modern-table td:nth-child(8) {
                width: 7.0% !important;
                text-align: left !important;
                padding-left: 6px !important;
                padding-right: 6px !important;
            }

            #table-container .modern-table th:nth-child(9),
            #table-container .modern-table td:nth-child(9) { width: 7.0% !important; }

            #table-container .modern-table th:nth-child(10),
            #table-container .modern-table td:nth-child(10) { width: 8.0% !important; }

            #table-container .modern-table th:nth-child(11),
            #table-container .modern-table td:nth-child(11) {
                width: 8.0% !important;
                text-align: left !important;
                padding-left: 12px !important;
                padding-right: 6px !important;
            }

            #table-container .modern-table th:nth-child(12),
            #table-container .modern-table td:nth-child(12) {
                width: 10.0% !important;
                min-width: 0 !important;
                text-align: center !important;
                padding-left: 4px !important;
                padding-right: 4px !important;
            }

            #table-container .modern-table thead th:nth-child(12) {
                white-space: normal !important;
                overflow-wrap: normal !important;
                line-height: 1.3 !important;
            }

            #table-container .modern-table th:nth-child(13),
            #table-container .modern-table td:nth-child(13) {
                width: 7.0% !important;
                min-width: 0 !important;
                text-align: center !important;
                padding-left: 6px !important;
                padding-right: 6px !important;
            }

            #table-container .modern-table th:nth-child(14),
            #table-container .modern-table td:nth-child(14) {
                width: 18.0% !important;
                min-width: 0 !important;
            }

            #table-container .modern-table th:nth-child(10),
            #table-container .modern-table td:nth-child(10) { min-width: 126px !important; }

            #table-container .modern-table th:nth-child(11),
            #table-container .modern-table td:nth-child(11) { min-width: 112px !important; }

            #table-container .modern-table td:nth-child(13) .badge {
                margin: 0 !important;
                min-width: 72px !important;
            }

            #table-container .modern-table td.actions-cell {
                display: table-cell !important;
                white-space: nowrap !important;
                overflow: visible !important;
            }

            #table-container .modern-table td.actions-cell .action-row {
                display: inline-flex !important;
                align-items: center !important;
                justify-content: center !important;
                flex-wrap: nowrap !important;
                gap: 4px !important;
                width: auto !important;
                max-width: 100% !important;
            }

            #table-container .modern-table td.actions-cell .action-btn {
                min-height: 31px !important;
                padding: 6px 6px !important;
                font-size: 10px !important;
                border-radius: 7px !important;
            }

            #table-container .modern-table td.actions-cell .action-btn.icon-only {
                width: 28px !important;
                min-width: 28px !important;
                height: 31px !important;
                padding: 0 !important;
            }

            #table-container .modern-table thead th,
            #table-container .modern-table tbody td {
                text-align: center !important;
            }

            #table-container .modern-table tbody td:nth-child(11) {
                text-align: center !important;
                padding-left: 5px !important;
                padding-right: 5px !important;
            }

            #table-container .modern-table td .name-cell,
            #table-container .modern-table td .muted {
                text-align: center !important;
            }

            #table-container .modern-table td .paket-cell {
                align-items: center !important;
            }
        }



    /* =========================================================
       Tampilan Import Excel — UI ONLY
       Tidak mengubah proses import / endpoint / database.
       ========================================================= */
    #import-add-panel .import-excel-intro {
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 16px;
        margin-bottom: 14px;
        border: 1px solid #d7eadf;
        border-radius: 12px;
        background: #f4fbf7;
    }

    #import-add-panel .import-excel-icon {
        width: 48px;
        height: 48px;
        flex: 0 0 48px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 12px;
        background: #1fa45a;
        color: #fff;
        font-size: 21px;
        box-shadow: 0 6px 16px rgba(31, 164, 90, .18);
    }

    #import-add-panel .import-excel-title {
        color: #26384a;
        font-size: 17px;
        line-height: 1.25;
        font-weight: 800;
    }

    #import-add-panel .import-excel-subtitle {
        margin-top: 4px;
        color: #6c7c8d;
        font-size: 13px;
        line-height: 1.45;
    }

    #import-add-panel .import-excel-steps {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 8px;
        margin-bottom: 14px;
    }

    #import-add-panel .import-excel-step {
        min-height: 50px;
        display: flex;
        align-items: center;
        gap: 9px;
        padding: 10px 12px;
        border: 1px solid #dde6ee;
        border-radius: 10px;
        background: #fff;
        color: #536273;
        box-sizing: border-box;
    }

    #import-add-panel .import-excel-step span {
        width: 27px;
        height: 27px;
        flex: 0 0 27px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        background: #e8f7ef;
        color: #168348;
        font-size: 13px;
        font-weight: 800;
    }

    #import-add-panel .import-excel-step strong {
        font-size: 12.5px;
        line-height: 1.3;
        font-weight: 700;
    }

    #import-add-panel .import-excel-upload {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding: 20px;
        border: 1.5px dashed #a9bfd3;
        border-radius: 12px;
        background: #fbfdff;
        text-align: center;
    }

    #import-add-panel .import-excel-upload-icon {
        width: 50px;
        height: 50px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 10px;
        border-radius: 14px;
        background: #e8f7ef;
        color: #1f9d55;
        font-size: 21px;
    }

    #import-add-panel .import-excel-upload-title {
        color: #2d4054;
        font-size: 14px;
        font-weight: 800;
    }

    #import-add-panel .import-excel-upload-hint {
        margin-top: 4px;
        color: #8291a2;
        font-size: 12px;
    }

    #import-add-panel .import-excel-file-input {
        width: min(100%, 430px);
        margin-top: 13px;
        padding: 5px;
        border: 1px solid #dce6ee;
        border-radius: 9px;
        background: #fff;
        color: #667788;
        font-size: 12px;
        box-sizing: border-box;
    }

    #import-add-panel .import-excel-file-input::file-selector-button {
        margin-right: 10px;
        padding: 9px 13px;
        border: 0;
        border-radius: 7px;
        background: #1f9d55;
        color: #fff;
        font-weight: 700;
        cursor: pointer;
    }

    #import-add-panel .import-excel-template {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        margin-top: 14px;
        padding: 13px 14px;
        border: 1px solid #dde6ee;
        border-radius: 10px;
        background: #f8fafc;
    }

    #import-add-panel .import-excel-template-text {
        display: flex;
        flex-direction: column;
        gap: 3px;
        min-width: 0;
    }

    #import-add-panel .import-excel-template-text strong {
        color: #334155;
        font-size: 13px;
    }

    #import-add-panel .import-excel-template-text span {
        color: #7a8998;
        font-size: 12px;
        line-height: 1.4;
    }

    #import-add-panel .import-excel-download {
        flex: 0 0 auto;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        padding: 9px 12px;
        border: 1px solid #add7bd;
        border-radius: 8px;
        background: #fff;
        color: #168348;
        text-decoration: none;
        font-size: 12.5px;
        font-weight: 800;
        white-space: nowrap;
    }

    #import-add-panel .import-excel-download:hover {
        background: #f0faf4;
    }

    #import-add-panel .import-excel-actions {
        padding-top: 16px;
    }

    #import-add-panel .import-excel-submit {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        background: #1f9d55;
        color: #fff;
    }

    #import-add-panel .import-excel-submit:hover {
        background: #188b4b;
    }

    @media (max-width: 620px) {
        #import-add-panel .import-excel-steps {
            grid-template-columns: 1fr;
        }

        #import-add-panel .import-excel-template {
            align-items: stretch;
            flex-direction: column;
        }

        #import-add-panel .import-excel-download {
            width: 100%;
            box-sizing: border-box;
        }
    }

    

        /* =========================================================
           MOBILE RESPONSIVE FIX FINAL — UI ONLY
           Memperbaiki scroll/touch modal dan kenyamanan layar kecil.
           Tidak mengubah query, endpoint, role, data, atau alur bisnis.
           ========================================================= */
        @media (max-width: 820px) {
            html, body { max-width: 100%; overflow-x: hidden; }
            #add-modal, #edit-modal, #message-modal {
                align-items: flex-start !important;
                justify-content: center !important;
                padding: max(8px, env(safe-area-inset-top)) 8px max(8px, env(safe-area-inset-bottom)) !important;
                overflow: hidden !important;
            }
            #add-modal .modal-box, #edit-modal .modal-box, #message-modal .modal-box {
                width: min(100%, 700px) !important;
                max-width: 100% !important;
                height: auto !important;
                max-height: calc(100dvh - 16px) !important;
                margin: 0 !important;
                display: flex !important;
                flex-direction: column !important;
                overflow: hidden !important;
                border-radius: 12px !important;
            }
            #edit-modal .modal-box { height: calc(100dvh - 16px) !important; }
            #add-modal .modal-header, #edit-modal .modal-header, #message-modal .modal-header {
                flex: 0 0 auto; position: relative; z-index: 3;
            }
            #add-modal .modal-scroll-body {
                flex: 1 1 auto;
                min-height: 0;
                overflow-y: auto !important;
                overflow-x: hidden !important;
                -webkit-overflow-scrolling: touch;
                overscroll-behavior: contain;
                padding: 16px !important;
                touch-action: pan-y;
            }
            #edit-modal .modal-iframe { flex: 1 1 auto; min-height: 0; height: 100%; }
            #message-modal .message-body, #message-modal .modal-body, #message-modal #message-content {
                max-width: 100%; overflow-wrap: anywhere;
            }
            #add-modal .grid, #edit-modal .grid { flex-direction: column !important; gap: 12px !important; }
            #add-modal .col, #edit-modal .col {
                width: 100% !important; min-width: 0 !important; flex: 1 1 auto !important;
            }
            #add-modal input, #add-modal select, #add-modal textarea,
            #edit-modal input, #edit-modal select, #edit-modal textarea {
                max-width: 100% !important; min-height: 44px; font-size: 16px !important;
            }
            #add-modal input[type="file"] { width: 100%; min-width: 0; max-width: 100%; }
            #add-modal .actions {
                flex-wrap: wrap; gap: 8px !important; padding-top: 16px !important;
                padding-bottom: max(4px, env(safe-area-inset-bottom));
            }
            #add-modal .actions .btn { min-height: 44px; }
            #import-add-panel .import-excel-steps { grid-template-columns: 1fr !important; }
            #import-add-panel .import-excel-template { flex-direction: column !important; align-items: stretch !important; }
            #import-add-panel .import-excel-download, #import-add-panel .import-excel-submit {
                width: 100%; justify-content: center; min-height: 44px;
            }
        }
        @media (max-width: 480px) {
            #add-modal, #edit-modal, #message-modal { padding-left: 6px !important; padding-right: 6px !important; }
            #add-modal .modal-box, #edit-modal .modal-box, #message-modal .modal-box {
                max-height: calc(100dvh - 12px) !important;
            }
            #edit-modal .modal-box { height: calc(100dvh - 12px) !important; }
            #add-modal .modal-scroll-body { padding: 14px !important; }
            #add-modal .actions { flex-direction: column-reverse !important; }
            #add-modal .actions .btn { width: 100% !important; }
        }
        /* Memperbaiki tampilan konfirmasi hapus */
.swal2-container {
    z-index: 999999 !important;
}

.swal2-popup {
    z-index: 999999 !important;
}


/* =========================================================
   TAMPILAN BARU BIAYA INSTALASI SAMIRAN
   CSS dibatasi pada #biaya-instalasi agar dashboard utama
   dan fungsi PHP/JavaScript yang lain tidak ikut berubah.
   ========================================================= */
#biaya-instalasi {
    background: #f3f6fb !important;
    color: #243247;
    padding: 26px clamp(14px, 3vw, 34px) 36px !important;
    border-radius: 0 !important;
    box-shadow: none !important;
    font-family: 'Segoe UI', Tahoma, sans-serif;
}
#biaya-instalasi > div:first-child {
    background: linear-gradient(120deg, #203b63 0%, #2f6fa8 100%);
    color: #fff;
    padding: 22px 26px;
    margin: -26px calc(clamp(14px, 3vw, 34px) * -1) 24px !important;
    border-radius: 0 0 14px 14px;
    box-shadow: 0 5px 18px rgba(25, 55, 90, .16);
}
#biaya-instalasi > div:first-child h2 {
    color: #fff !important;
    font-size: clamp(20px, 2.4vw, 27px);
    font-weight: 700;
    letter-spacing: .1px;
}
#biaya-instalasi > div:first-child button {
    background: #fff !important;
    color: #285b8e !important;
    border: 1px solid rgba(255,255,255,.5) !important;
    border-radius: 8px !important;
    padding: 10px 16px !important;
    font-weight: 700;
    box-shadow: 0 3px 10px rgba(0,0,0,.12);
}
#biaya-instalasi > p {
    color: #64748b !important;
    margin: 0 0 18px;
    font-size: 14px;
}
#form-biaya-instalasi {
    background: #fff;
    padding: 22px;
    border: 1px solid #e5ebf3;
    border-radius: 14px;
    box-shadow: 0 5px 18px rgba(31, 55, 82, .06);
    grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)) !important;
    gap: 16px !important;
    margin-bottom: 26px !important;
}
#biaya-instalasi label {
    display: block;
    color: #34445b;
    font-size: 13px;
    font-weight: 650;
    margin-bottom: 5px;
}
#biaya-instalasi input,
#biaya-instalasi select {
    width: 100%;
    min-height: 43px;
    padding: 10px 12px !important;
    margin-top: 4px !important;
    border: 1px solid #d9e2ee;
    border-radius: 8px;
    background: #fbfdff;
    color: #253449;
    font: inherit;
    box-sizing: border-box;
    outline: none;
    transition: border-color .15s ease, box-shadow .15s ease;
}

#biaya-instalasi table select{
    width: auto;
    min-width: 102px;
    min-height: 32px !important;
    padding: 6px 8px !important;
    margin-top: 0 !important;
    font-size: 11.5px !important;
}
#biaya-instalasi table button {
    width: auto !important;
    min-height: 32px !important;
    padding: 7px 9px !important;
    margin-top: 0 !important;
    flex: 0 0 auto !important;
}
#biaya-instalasi table th:last-child {
    text-align: center !important;
    white-space: nowrap !important;
    padding-right: 16px !important;
    padding-left: 8px !important;
}
#biaya-instalasi table td:last-child {
    text-align: right !important;
    white-space: nowrap !important;
    padding-right: 16px !important;
    padding-left: 8px !important;
}
#biaya-instalasi input:focus,
#biaya-instalasi select:focus {
    border-color: #3498db;
    box-shadow: 0 0 0 3px rgba(52,152,219,.13);
}
#biaya-instalasi #toolbar-biaya-instalasi .search-box input {
    width: 100%;
    min-width: 0;
    min-height: 0 !important;
    height: auto;
    font: revert;
    margin-top: 0 !important;
    padding: 5px !important;
    background: transparent !important;
    border: 0 !important;
    border-radius: 0 !important;
    box-shadow: none !important;
}
#biaya-instalasi #toolbar-biaya-instalasi .search-box input:focus {
    border: 0 !important;
    box-shadow: none !important;
    outline: none !important;
}
#form-biaya-instalasi button[type="submit"] {
    min-height: 43px;
    background: #269b68 !important;
    border-radius: 8px !important;
    box-shadow: 0 4px 10px rgba(38,155,104,.18);
}
#biaya-instalasi > h3 {
    color: #243b5a;
    font-size: 20px;
    margin: 0 0 12px;
}
#biaya-instalasi > div:has(> #btn-data-aktif) {
    gap: 8px !important;
    margin: 14px 0 16px !important;
}
#biaya-instalasi #btn-data-aktif,
#biaya-instalasi #btn-riwayat-biaya {
    border-radius: 8px !important;
    padding: 10px 17px !important;
    font-weight: 650;
    box-shadow: 0 2px 7px rgba(31,55,82,.08);
}
#biaya-instalasi #panel-data-aktif,
#biaya-instalasi #panel-riwayat-biaya {
    overflow-x: auto !important;
}
#biaya-instalasi #panel-riwayat-biaya {
    margin-top: 16px !important;
}
#biaya-instalasi #panel-riwayat-biaya h3 {
    color: #243b5a;
    font-size: 17px;
    margin: 4px 4px 14px;
}
#biaya-instalasi table {
    width: 100% !important;
    min-width: 960px !important;
    table-layout: auto !important;
}
#biaya-instalasi table thead tr {
    background: #3498db !important;
    color: #fff;
}
#biaya-instalasi table thead th {
    padding: 14px 12px !important;
    text-align: left;
    font-size: 11px;
    letter-spacing: .35px;
    text-transform: uppercase;
    white-space: nowrap;
}
#biaya-instalasi table thead th:first-child {
    border-radius: 7px 0 0 0;
}
#biaya-instalasi table thead th:last-child {
    border-radius: 0 7px 0 0;
}
#biaya-instalasi table tbody td {
    padding: 13px 12px !important;
    border-bottom: 1px solid #edf1f6;
    vertical-align: middle;
}
#biaya-instalasi table tbody tr:nth-child(even) {
    background: #f8fbff;
}
#biaya-instalasi table tbody tr:hover {
    background: #edf6ff;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table {
    width: 100% !important;
    min-width: 1320px !important;
    table-layout: fixed !important;
    font-family: inherit !important;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th,
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table td,
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table select,
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table button {
    font-family: inherit !important;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th {
    padding: 12px 8px !important;
    font-size: 13px;
    font-weight: 600;
    letter-spacing: .4px;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table td {
    padding: 12px 8px !important;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th:nth-child(1),
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table td:nth-child(1) {
    width: 5%;
    text-align: center !important;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th:nth-child(2),
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table td:nth-child(2) {
    width: 11%;
    text-align: center !important;
    white-space: nowrap;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th:nth-child(3),
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table td:nth-child(3) {
    width: 17%;
    text-align: left !important;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th:nth-child(4),
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table td:nth-child(4) {
    width: 10%;
    text-align: center !important;
    white-space: nowrap;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th:nth-child(5),
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table td:nth-child(5) {
    width: 12%;
    text-align: center;
    white-space: nowrap;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th:nth-child(6),
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table td:nth-child(6) {
    width: 10%;
    text-align: center;
    white-space: nowrap;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th:nth-child(7),
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table td:nth-child(7) {
    width: 12%;
    text-align: center;
    white-space: nowrap;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th:nth-child(8),
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table td:nth-child(8) {
    width: 10%;
    text-align: left !important;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th:nth-child(9),
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table td:nth-child(9) {
    width: 13%;
    text-align: center !important;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th:nth-child(1),
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th:nth-child(2),
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th:nth-child(4),
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th:nth-child(5),
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th:nth-child(6),
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th:nth-child(7),
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th:nth-child(8),
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table th:nth-child(9) {
    text-align: center !important;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table td:nth-child(8) {
    text-align: center !important;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table select {
    min-width: 0 !important;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table select[data-role="status-biaya"] {
    width: 104px !important;
    min-width: 104px !important;
    color: #fff !important;
    text-align: center;
    text-align-last: center;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table td:last-child {
    padding-right: 4px !important;
    padding-left: 4px !important;
    text-align: center !important;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table select[data-role="status-biaya"][data-status="Lunas"] {
    background: #3498db !important;
}
#biaya-instalasi #panel-data-aktif .biaya-instalasi-data-table select[data-role="status-biaya"][data-status="Belum Lunas"] {
    background: #e74c3c !important;
}
#modal-edit-biaya-instalasi > div {
    border: 1px solid #e5ebf3;
    box-shadow: 0 18px 55px rgba(15,35,60,.25);
}
#modal-edit-biaya-instalasi h3 {
    color: #285b8e !important;
}
#form-edit-biaya-instalasi button[type="submit"] {
    background: #287fbd !important;
    border-radius: 8px !important;
}
#form-edit-biaya-instalasi button[type="button"] {
    background: #8795a6 !important;
    border-radius: 8px !important;
}
@media (max-width: 640px) {
    #biaya-instalasi {
        padding: 18px 12px 26px !important;
    }
    #biaya-instalasi > div:first-child {
        margin: -18px -12px 20px !important;
        padding: 18px 14px;
        align-items: flex-start !important;
    }
    #biaya-instalasi > div:first-child button {
        width: 100%;
        justify-content: center;
    }
    #form-biaya-instalasi {
        padding: 15px;
        grid-template-columns: 1fr !important;
    }
    #biaya-instalasi #panel-data-aktif,
    #biaya-instalasi #panel-riwayat-biaya {
        padding: 8px;
    }
}

/* Beri ruang cukup agar opsi "Sisa Tagihan 2025" tidak terpotong. */
.table-actions .month-period-filter {
    box-sizing: border-box !important;
    flex: 0 0 205px !important;
    width: 205px !important;
    min-width: 205px !important;
    gap: 8px !important;
}

.table-actions .month-period-filter > i {
    flex: 0 0 auto !important;
}

.table-actions .month-period-filter select {
    flex: 1 1 auto !important;
    width: auto !important;
    min-width: 0 !important;
    white-space: nowrap;
}

/* Dropdown periode khusus agar menu opsi tetap berada di dalam viewport. */
.period-select-native {
    display: none !important;
}

.period-select-trigger {
    display: flex !important;
    flex: 1 1 auto !important;
    align-items: center !important;
    justify-content: space-between !important;
    gap: 8px !important;
    width: 100% !important;
    min-width: 0 !important;
    min-height: 36px !important;
    padding: 6px 4px !important;
    border: 0 !important;
    border-radius: 6px !important;
    background: transparent !important;
    color: #172b4d !important;
    font: inherit !important;
    text-align: left !important;
    cursor: pointer;
}

.period-select-trigger:focus-visible {
    outline: 2px solid #3498db !important;
    outline-offset: 1px;
}

.period-select-trigger-label {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.period-select-trigger-arrow {
    flex: 0 0 auto;
    width: 0;
    height: 0;
    border-top: 5px solid #475569;
    border-right: 4px solid transparent;
    border-left: 4px solid transparent;
}

.period-select-menu {
    position: fixed;
    z-index: 10000;
    display: none;
    box-sizing: border-box;
    margin: 0;
    padding: 5px;
    overflow-x: hidden;
    overflow-y: auto;
    border: 1px solid #d6e0ea;
    border-radius: 10px;
    background: #fff;
    box-shadow: 0 12px 28px rgba(15, 35, 60, .2);
    overscroll-behavior: contain;
    -webkit-overflow-scrolling: touch;
}

.period-select-menu.is-open {
    display: block;
}

.period-select-option {
    display: flex;
    align-items: center;
    min-height: 40px;
    box-sizing: border-box;
    padding: 8px 11px;
    border-radius: 7px;
    color: #172b4d;
    font-size: 14px;
    line-height: 1.25;
    overflow-wrap: anywhere;
    cursor: pointer;
}

.period-select-option:hover,
.period-select-option:focus-visible,
.period-select-option[aria-selected="true"] {
    outline: none;
    background: #2167cf;
    color: #fff;
}

@media (max-width: 560px) {
    .table-actions {
        flex-direction: column !important;
        align-items: stretch !important;
    }

    .table-actions .month-period-filter {
        flex: 1 1 auto !important;
        width: 100% !important;
        min-width: 0 !important;
    }
}

/* Pisahkan label periode dan nominal tagihan agar badge tidak menimpa harga. */
#table-container .modern-table .bill-period-badge {
    display: inline-flex !important;
    align-items: center !important;
    max-width: 100% !important;
    padding: 4px 7px !important;
    font-size: 10px !important;
    line-height: 1.25 !important;
    white-space: nowrap !important;
    vertical-align: middle !important;
}

#table-container .modern-table .bill-amount-value {
    display: inline-block !important;
    white-space: nowrap !important;
}
.arrears-toggle {
    border: 0;
    font-family: inherit;
    cursor: pointer;
}
.arrears-popover {
    position: fixed;
    z-index: 1000;
    box-sizing: border-box;
    width: max-content;
    max-width: min(320px, calc(100vw - 16px));
    padding: 4px;
    overflow-y: auto;
    overscroll-behavior: contain;
    background: #fff;
    color: var(--dark);
    border: 1px solid #e6eef6;
    border-radius: 8px;
    box-shadow: 0 8px 24px rgba(15, 23, 42, .16);
}
.arrears-item {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: 12px;
    width: 100%;
    min-height: 36px;
    padding: 6px 8px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: inherit;
    font: inherit;
    font-size: 13px;
    text-align: left;
    cursor: pointer;
}
.arrears-item:hover, .arrears-item:focus-visible { background: #f1f5f9; }
.arrears-item strong { white-space: nowrap; text-align: right; }
@media (pointer: coarse) {
    .arrears-item { min-height: 44px; }
}

#table-container .modern-table .bill-amount-cell .tagihan-diskon-note {
    display: block !important;
    margin-top: 4px !important;
    line-height: 1.3 !important;
}

@media (min-width: 821px) {
    #table-container .modern-table td.bill-period-cell {
        padding-left: 5px !important;
        padding-right: 5px !important;
        text-align: center !important;
    }

    #table-container .modern-table td.bill-amount-cell {
        padding-left: 5px !important;
        padding-right: 5px !important;
        text-align: center !important;
    }
}

</style>
</head>
<body>

    <div class="header">
        <h1><i class="fas fa-file-invoice-dollar"></i> Dashboard Billing <?= htmlspecialchars($dashboardWilayah); ?></h1>
        <div class="header-actions">
            <div class="user-info">
                <i class="fas fa-user-circle"></i>
                <span><?= htmlspecialchars($_SESSION['username']); ?></span>
            </div>
            <a href="monitoring_pppoe.php" class="monitor-btn">
                <i class="fas fa-map-location-dot"></i> Monitoring PPPoE
            </a>
            <a href="#biaya-instalasi"
              class="monitor-btn"
              style="background:#16a085;"
              onclick="event.preventDefault(); document.body.classList.add('mode-biaya-instalasi');">
            <i  class="fas fa-screwdriver-wrench"></i> Biaya Instalasi
           </a>
            <?php if ($canAccessAnalitikSalam): ?>
                <a href="analitik_salam.php" class="analytics-btn">
                    <i class="fas fa-chart-column"></i> Ringkasan Analitik
                </a>
            <?php endif; ?>
            <?php if ($isSuperAdminSalam): ?>
                <a href="kelola_admin.php" class="manage-btn">
                    <i class="fas fa-users-cog"></i> Kelola Admin
                </a>
                <a href="laporan_salam.php" class="report-btn">
                    <i class="fas fa-file-export"></i> Laporan
                </a>
            <?php endif; ?>
            <a href="#" onclick="confirmLogout(event)" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </div>

    <div class="container">

        <div class="stats-cards">
            <div class="stat-card" data-filter="all" onclick="filterByStatus('all')">
                <div class="icon bg-primary"><i class="fas fa-users"></i></div>
                <div class="stat-info">
                    <h3 id="total-pelanggan">...</h3>
                    <p>Total Pelanggan</p>
                </div>
            </div>
            <div class="stat-card" data-filter="aktif" onclick="filterByStatus('aktif')">
                <div class="icon bg-active"><i class="fas fa-user-check"></i></div>
                <div class="stat-info">
                    <h3 id="pelanggan-aktif">...</h3>
                    <p>Pelanggan Aktif</p>
                </div>
            </div>
            <div class="stat-card" data-filter="tidak aktif" onclick="filterByStatus('tidak aktif')">
                <div class="icon bg-inactive"><i class="fas fa-user-slash"></i></div>
                <div class="stat-info">
                    <h3 id="pelanggan-tidak-aktif">...</h3>
                    <p>Pelanggan Tidak Aktif</p>
                </div>
            </div>
            <div class="stat-card" data-filter="lunas" onclick="filterByStatus('lunas')">
                <div class="icon bg-success"><i class="fas fa-check-circle"></i></div>
                <div class="stat-info">
                    <h3 id="tagihan-lunas">...</h3>
                    <p id="label-lunas-periode">Lunas Bulan Ini</p>
                </div>
            </div>
            <div class="stat-card" data-filter="belum lunas" onclick="filterByStatus('belum lunas')">
                <div class="icon bg-danger"><i class="fas fa-clock"></i></div>
                <div class="stat-info">
                    <h3 id="tagihan-belum-lunas">...</h3>
                    <p id="label-belum-lunas-periode">Belum Lunas Bulan Ini</p>
                </div>
            </div>
            <div class="stat-card" data-filter="diskon" onclick="filterByStatus('diskon')" title="Klik untuk menampilkan pelanggan dengan potongan diskon">
                <div class="icon" style="background: linear-gradient(135deg, #8e44ad, #9b59b6);"><i class="fas fa-tags"></i></div>
                <div class="stat-info">
                    <h3 id="total-diskon" style="color: #6b21a8;">...</h3>
                    <p>Pelanggan Diskon</p>
                </div>
            </div>
        </div>

       <div class="table-header">
    <h2><i class="fas fa-list"></i> Daftar Billing Pelanggan</h2>
    
        <div class="table-actions">
                <div class="search-box month-period-filter" style="min-width:150px;">
                    <i class="fas fa-calendar-alt"></i>
                    <select id="periode-bulan" autocomplete="off" aria-label="Bulan tagihan" style="width:100%;border:0;outline:0;background:transparent;padding:8px 4px;">
                        <?php foreach ($dashboardBulanOptions as $bulanKey => $bulanLabel): ?>
                            <option value="<?= htmlspecialchars((string) $bulanKey); ?>" <?= (string) $bulanKey === (string) $dashboardCurrentMonth ? 'selected' : ''; ?>><?= htmlspecialchars($bulanLabel); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="search-box" style="min-width:115px;">
                    <i class="fas fa-calendar"></i>
                    <select id="periode-tahun" autocomplete="off" aria-label="Tahun tagihan" style="width:100%;border:0;outline:0;background:transparent;padding:8px 4px;">
                        <?php foreach ($dashboardYearOptions as $tahunOption): ?>
                            <option value="<?= (int)$tahunOption; ?>" <?= (int)$tahunOption === (int)date('Y') ? 'selected' : ''; ?>><?= (int)$tahunOption; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="search" placeholder="Cari pelanggan / alamat...">
                </div>
                <button class="action-btn btn-create" onclick="openAddModal()">
                    <i class="fas fa-plus"></i> Tambah Pelanggan
                </button>
            </div>
        </div>
            <div id="add-modal" style="display:none;">
    <div class="backdrop" onclick="closeAddModal()"></div>
    <div class="modal-box">
        <div class="modal-header">
            <div class="modal-title">Tambah Pelanggan Baru</div>
            <button class="modal-close" onclick="closeAddModal()"><i class="fas fa-times"></i></button>
        </div>
                    <div class="modal-scroll-body" style="padding: 20px;">
                        <?php if ($isSuperAdminSalam): ?>
                        <div id="add-customer-tabs" style="display:flex;gap:8px;margin-bottom:18px;background:#f3f6f9;padding:5px;border-radius:10px;">
                            <button type="button" id="tab-add-manual" onclick="switchAddCustomerMode('manual')" style="flex:1;border:0;border-radius:7px;padding:10px 12px;cursor:pointer;font-weight:700;background:#3498db;color:#fff;">
                                <i class="fas fa-user-plus"></i> Tambah Manual
                            </button>
                            <button type="button" id="tab-add-import" onclick="switchAddCustomerMode('import')" style="flex:1;border:0;border-radius:7px;padding:10px 12px;cursor:pointer;font-weight:700;background:transparent;color:#52606d;">
                                <i class="fas fa-file-excel"></i> Import Excel
                            </button>
                        </div>
                        <?php endif; ?>

                        <div id="manual-add-panel">
                        <form id="add-customer-form" enctype="multipart/form-data">
                            <div class="grid">
                                <div class="col">
                                    <label class="small">ID Pelanggan</label>
                                    <input type="text" name="id_pelanggan">
                                </div>
                                <div class="col">
                                    <label class="small">Nama Lengkap</label>
                                    <input type="text" name="nama" required>
                                </div>
                            </div>
                            <div class="grid" style="margin-top:12px">
                                <div class="col">
                                    <label class="small">Paket</label>
                                    <input type="text" name="paket" placeholder="" required>
                                </div>
                                <div class="col">
                                    <label class="small">Nomor WhatsApp</label>
                                    <input type="text" name="nomor_pelanggan" placeholder="Contoh: 628123456789">
                                </div>
                            </div>
                            <div class="grid" style="margin-top:12px">
                                <div class="col">
                                    <label class="small">Kode Pelanggan</label>
                                    <input type="text" name="kode_pelanggan" placeholder="Contoh: SLM001">
                                </div>
                                <div class="col">
                                    <label class="small" for="add-alamat">Wilayah</label>
                                    <input type="text" id="add-alamat" name="alamat" list="alamat-salam-options" autocomplete="off" value="<?= $canAccessAllWilayah ? '' : htmlspecialchars(salamWilayahLogin()); ?>" placeholder="<?= $canAccessAllWilayah ? 'Pilih atau ketik nama daerah' : 'Wilayah akun'; ?>" <?= $canAccessAllWilayah ? '' : 'readonly'; ?>>
                                </div>
                            </div>
                            <datalist id="alamat-salam-options">
                                <?php foreach ($alamatWilayahResmi as $wilayahOption): ?>
                                    <option value="<?= htmlspecialchars($wilayahOption); ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                            <div class="col" style="margin-top:12px">
                                <label class="small" for="add-detail-alamat">Detail Alamat (opsional)</label>
                                <input type="text" id="add-detail-alamat" name="detail_alamat" maxlength="255" placeholder="RT 003/RW 002, dekat balai desa" <?= $detailAlamatTersedia ? '' : 'disabled'; ?>>
                            </div>
                            <div class="grid" style="margin-top:12px">
                                <div class="col">
                                    <label class="small" for="add-merek-router">Merek Router (opsional)</label>
                                    <select id="add-merek-router" name="merek_router">
                                        <option value="">Pilih merek router</option>
                                        <?php foreach (salamPilihanMerekRouter() as $merek): ?>
                                            <option value="<?= htmlspecialchars($merek); ?>"><?= htmlspecialchars($merek); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col">
                                    <label class="small" for="add-keterangan-pelanggan">Keterangan Pelanggan (opsional)</label>
                                    <input type="text" id="add-keterangan-pelanggan" name="keterangan_pelanggan" maxlength="500" value="">
                                </div>
                            </div>
                            <div class="grid" style="margin-top:12px">
                                <div class="col">
                                    <label class="small">Tarif Langganan / Tagihan Awal</label>
                                    <input type="number" name="tagihan" value="" required>
                                </div>
                                <div class="col">
                                    <label class="small">Tanggal Pasang</label>
                                    <input type="text" name="tanggal_pasang" placeholder="">
                                </div>
                            </div>
                            <div class="grid" style="margin-top:12px;background:#faf5ff;padding:12px;border-radius:8px;border:1px solid #f3e8ff;">
                                <div class="col">
                                    <label class="small" style="font-weight:700;color:#6b21a8;">🏷️ Potongan Diskon (Rp) <span style="font-weight:400;color:#9333ea;font-size:11px;">(opsional)</span></label>
                                    <input type="number" name="nominal_diskon" min="0" step="0.01" placeholder="0" style="border-color:#d8b4fe;">
                                </div>
                                <div class="col">
                                    <label class="small" style="font-weight:700;color:#6b21a8;">Keterangan / Alasan Diskon</label>
                                    <input type="text" name="keterangan_diskon" placeholder="Contoh: disk 20k / Promo khusus" style="border-color:#d8b4fe;">
                                </div>
                            </div>
                            <div style="margin-top:18px;padding-top:15px;border-top:1px solid #e9eef3;">
                                <div style="font-weight:700;color:#2c3e50;margin-bottom:10px;"><i class="fas fa-id-card"></i> Data Identitas & Lokasi <span style="font-weight:400;color:#7f8c8d;font-size:12px;">(opsional)</span></div>
                                <div class="grid">
                                    <div class="col">
                                        <label class="small">Nama sesuai KTP</label>
                                        <input type="text" name="nama_ktp">
                                    </div>
                                    <div class="col">
                                        <label class="small">NIK</label>
                                        <input type="text" name="nik" inputmode="numeric" maxlength="32">
                                    </div>
                                </div>
                                <div class="grid" style="margin-top:12px">
                                    <div class="col">
                                        <label class="small">Koordinat X / Longitude <span style="font-weight:400;color:#7f8c8d;">(opsional)</span></label>
                                        <input type="number" name="koordinat_x" min="-180" max="180" step="any" placeholder="Contoh: 110.483205">
                                    </div>
                                    <div class="col">
                                        <label class="small">Koordinat Y / Latitude <span style="font-weight:400;color:#7f8c8d;">(opsional)</span></label>
                                        <input type="number" name="koordinat_y" min="-90" max="90" step="any" placeholder="Contoh: -7.852331">
                                    </div>
                                </div>
                                <div class="note">Koordinat Billing hanya membantu pencocokan. Isi X dan Y berpasangan; titik peta tetap berasal dari PPPoE.</div>
                                <div class="grid" style="margin-top:12px">
                                    <div class="col">
                                        <label class="small">Foto Rumah <span style="font-weight:400;color:#7f8c8d;">(opsional)</span></label>
                                        <input type="file" name="foto_rumah" accept="image/jpeg,image/png,image/webp">
                                    </div>
                                </div>
                                <div class="note">Maksimal foto 5 MB (JPG/PNG/WEBP).</div>
                            </div>
                            <div class="note">status pelanggan otomatis menjadi "Belum Lunas" jika taguhan > 0</div>

                            <div class="actions">
                                <button type="button" class="btn btn-muted" onclick="closeAddModal()">Batal</button>
                                <button type="submit" class="btn btn-primary">Simpan</button>
                            </div>
                        </form>
                        </div>

                        <?php if ($isSuperAdminSalam): ?>
                        <div id="import-add-panel" style="display:none;">
                            <div class="import-excel-intro">
                                <div class="import-excel-icon" aria-hidden="true">
                                    <i class="fas fa-file-excel"></i>
                                </div>
                                <div>
                                    <div class="import-excel-title">Import Excel</div>
                                    <div class="import-excel-subtitle">Tambahkan banyak pelanggan dari satu file.</div>
                                </div>
                            </div>

                            <div class="import-excel-steps" aria-label="Langkah import Excel">
                                <div class="import-excel-step">
                                    <span>1</span>
                                    <strong>Download template</strong>
                                </div>
                                <div class="import-excel-step">
                                    <span>2</span>
                                    <strong>Isi data pelanggan</strong>
                                </div>
                                <div class="import-excel-step">
                                    <span>3</span>
                                    <strong>Pilih file &amp; import</strong>
                                </div>
                            </div>

                            <form id="import-customer-form" enctype="multipart/form-data">
                                <div class="import-excel-upload">
                                    <div class="import-excel-upload-icon" aria-hidden="true">
                                        <i class="fas fa-cloud-upload-alt"></i>
                                    </div>
                                    <div class="import-excel-upload-title">Pilih file Excel dari perangkat</div>
                                    <div class="import-excel-upload-hint">File .xlsx &bull; Maksimal 5 MB</div>
                                    <input
                                        id="import-file-input"
                                        class="import-excel-file-input"
                                        type="file"
                                        name="file_import"
                                        accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                                        required
                                    >
                                </div>

                                <div class="import-excel-template">
                                    <div class="import-excel-template-text">
                                        <strong>Belum punya format Excel?</strong>
                                        <span>Gunakan template agar format data sesuai.</span>
                                    </div>
                                    <a href="template_import_pelanggan.xlsx" download class="import-excel-download">
                                        <i class="fas fa-download"></i> Download Template
                                    </a>
                                </div>

                                <div class="actions import-excel-actions">
                                    <button type="button" class="btn btn-muted" onclick="closeAddModal()">Batal</button>
                                    <button type="submit" class="btn import-excel-submit">
                                        <i class="fas fa-file-import"></i> Import Data
                                    </button>
                                </div>
                            </form>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div id="table-container">
                </div>
        </div>

        <div class="pagination" id="pagination">
            </div>
        
<!-- BAGIAN BIAYA INSTALASI SAMIRAN -->
<section id="biaya-instalasi" style="
    margin:25px 0;
    padding:22px;
    background:#fff;
    border-radius:12px;
    box-shadow:0 2px 10px rgba(0,0,0,.08);
">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:20px;">
    <h2 style="color:#3498db;margin:0;">
        <i class="fas fa-screwdriver-wrench"></i>
        Biaya Instalasi Pelanggan
    </h2>

    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <?php if ($isSuperAdminSalam): ?>
        <button type="button" onclick="bukaImportBiayaInstalasi()"
            style="padding:11px 18px;background:#16a085;color:white;border:0;border-radius:7px;cursor:pointer;font-weight:bold;">
            <i class="fas fa-file-excel"></i> Import Excel
        </button>
        <?php endif; ?>
        <button type="button"
            onclick="document.body.classList.remove('mode-biaya-instalasi'); window.location.hash=''; window.scrollTo(0,0);"
            style="padding:11px 18px;background:#3498db;color:white;border:0;border-radius:7px;cursor:pointer;font-weight:bold;">
            <i class="fas fa-arrow-left"></i>
            Kembali ke Dashboard
        </button>
    </div>
</div>

    <p style="color:#666;">
        Pengelolaan biaya instalasi satu kali untuk setiap pelanggan.
        Data ini terpisah dari tagihan bulanan.
    </p>

    <form id="form-biaya-instalasi" style="
        display:grid;
        grid-template-columns:repeat(auto-fit,minmax(220px,1fr));
        gap:12px;
        margin-bottom:25px;
    ">
        <div>
            <label>Pilih Pelanggan</label>
            <select name="pelanggan_id" required style="width:100%;padding:11px;margin-top:6px;">
                <option value="">-- Pilih Pelanggan --</option>
                <?php
                $daftarPelangganInstalasi = $koneksi->query(
                    "SELECT id, id_pelanggan, nama
                     FROM pelanggan_salam
                     ORDER BY nama ASC"
                );

                if ($daftarPelangganInstalasi):
                    while ($pel = $daftarPelangganInstalasi->fetch_assoc()):
                ?>
                    <option value="<?= (int) $pel['id']; ?>">
                        <?= htmlspecialchars($pel['nama']); ?>
                        (<?= htmlspecialchars($pel['id_pelanggan']); ?>)
                    </option>
                <?php
                    endwhile;
                endif;
                ?>
            </select>
        </div>

        <div>
    <label>Nominal Biaya (Rp)</label>
    <input
        type="number"
        name="nominal"
        min="1"
        step="any"
        inputmode="numeric"
        placeholder="Ketik nominal biaya sendiri"
        required
        style="width:100%;padding:11px;margin-top:6px;box-sizing:border-box;">
</div>

        <div>
            <label>Tanggal Instalasi</label>
            <input type="date" name="tanggal_instalasi"
                style="width:100%;padding:11px;margin-top:6px;box-sizing:border-box;">
        </div>

        <div>
            <label>Status Pembayaran</label>
            <select name="status_bayar" required
                style="width:100%;padding:11px;margin-top:6px;">
                <option value="Belum Lunas">Belum Lunas</option>
                <option value="Lunas">Lunas</option>
            </select>
        </div>

        <div>
            <label>Tanggal Pembayaran</label>
            <input type="date" name="tanggal_bayar"
                style="width:100%;padding:11px;margin-top:6px;box-sizing:border-box;">
        </div>

        <div>
            <label>Keterangan</label>
            <input type="text" name="keterangan"
                placeholder="Keterangan tambahan"
                style="width:100%;padding:11px;margin-top:6px;box-sizing:border-box;">
        </div>

        <div style="display:flex;align-items:end;">
            <button type="submit" style="
                width:100%;padding:12px;background:#3498db;
                color:white;border:0;border-radius:7px;
                cursor:pointer;font-weight:bold;">
                <i class="fas fa-save"></i> Simpan Biaya Instalasi
            </button>
        </div>
    </form>

<?php if ($isSuperAdminSalam): ?>
<div id="modal-import-biaya-instalasi"
     style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:10000;align-items:center;justify-content:center;padding:15px;">
    <div style="background:#fff;padding:24px;border-radius:12px;width:100%;max-width:760px;max-height:90vh;overflow-y:auto;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;">
            <h3 style="margin:0;color:#2c3e50;"><i class="fas fa-file-excel"></i> Import Biaya Instalasi</h3>
            <button type="button" onclick="tutupImportBiayaInstalasi()"
                aria-label="Tutup import biaya instalasi" title="Tutup"
                style="width:36px;height:36px;background:#f1f5f9;color:#475569;border:0;border-radius:8px;cursor:pointer;">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <p style="color:#64748b;margin:0 0 16px;">
            Pilih file .xlsx. Pencocokan menggunakan ID Pelanggan; baris tanpa nominal dilewati.
            Biaya yang sudah ada akan diperbarui. Periksa pratinjau sebelum menyimpan.
        </p>
        <form id="form-import-biaya-instalasi" enctype="multipart/form-data">
            <label for="file-import-biaya">File Excel (.xlsx)</label>
            <input type="file" id="file-import-biaya" name="file_import" accept=".xlsx" required
                style="width:100%;padding:10px;margin:6px 0 16px;border:1px solid #d5deea;border-radius:7px;box-sizing:border-box;">
            <div id="hasil-pratinjau-biaya" style="display:none;margin-bottom:16px;"></div>
            <div style="display:flex;gap:10px;flex-wrap:wrap;justify-content:flex-end;">
                <button type="button" onclick="tutupImportBiayaInstalasi()"
                    style="padding:10px 16px;background:#8795a6;color:#fff;border:0;border-radius:7px;cursor:pointer;">
                    Batal
                </button>
                <button type="button" id="btn-pratinjau-biaya" onclick="pratinjauImportBiayaInstalasi()"
                    style="padding:10px 16px;background:#3498db;color:#fff;border:0;border-radius:7px;cursor:pointer;">
                    <i class="fas fa-magnifying-glass"></i> Pratinjau
                </button>
                <button type="button" id="btn-simpan-import-biaya" onclick="simpanImportBiayaInstalasi()"
                    style="display:none;padding:10px 16px;background:#16a085;color:#fff;border:0;border-radius:7px;cursor:pointer;">
                    <i class="fas fa-check"></i> Simpan Data
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- POPUP EDIT BIAYA INSTALASI -->
<div id="modal-edit-biaya-instalasi"
     style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.55);z-index:9999;align-items:center;justify-content:center;padding:15px;">

    <div style="background:white;padding:25px;border-radius:12px;width:100%;max-width:600px;max-height:90vh;overflow-y:auto;">

        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
            <h3 style="margin:0;color:#2c3e50;">
                <i class="fas fa-edit"></i> Edit Biaya Instalasi
            </h3>
            <button type="button" onclick="tutupEditBiayaInstalasi()"
                aria-label="Tutup form edit biaya instalasi" title="Tutup"
                style="width:36px;height:36px;display:inline-flex;align-items:center;justify-content:center;background:#f1f5f9;color:#475569;border:0;border-radius:8px;cursor:pointer;font-size:16px;">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form id="form-edit-biaya-instalasi">
            <input type="hidden" name="id">

            <div style="margin-bottom:12px;">
                <label for="edit-nama-pelanggan">Nama Pelanggan</label>
                <input type="text" id="edit-nama-pelanggan" list="daftar-pelanggan-edit"
                    autocomplete="off" placeholder="Ketik nama pelanggan" required
                    style="width:100%;padding:11px;margin-top:6px;box-sizing:border-box;">
                <input type="hidden" name="pelanggan_id" id="edit-pelanggan-id">
                <datalist id="daftar-pelanggan-edit">
                    <?php
                    $daftarPelangganEdit = $koneksi->query(
                        "SELECT id, id_pelanggan, nama
                         FROM pelanggan_salam
                         ORDER BY nama ASC"
                    );

                    if ($daftarPelangganEdit):
                        while ($pel = $daftarPelangganEdit->fetch_assoc()):
                    ?>
                        <option value="<?= htmlspecialchars($pel['nama'], ENT_QUOTES, 'UTF-8'); ?>"
                            label="<?= htmlspecialchars($pel['id_pelanggan'], ENT_QUOTES, 'UTF-8'); ?>"
                            data-pelanggan-id="<?= (int) $pel['id']; ?>"
                            data-id-pelanggan="<?= htmlspecialchars($pel['id_pelanggan'], ENT_QUOTES, 'UTF-8'); ?>"></option>
                    <?php
                        endwhile;
                    endif;
                    ?>
                </datalist>
            </div>

            <div style="margin-bottom:12px;">
                <label for="edit-id-pelanggan">ID Pelanggan</label>
                <input type="text" id="edit-id-pelanggan" readonly
                    style="width:100%;padding:11px;margin-top:6px;box-sizing:border-box;background:#f8fafc;color:#475569;">
            </div>

            <div style="margin-bottom:12px;">
                <label>Nominal Biaya (Rp)</label>
                <input type="number" name="nominal" min="1" step="any"
                    style="width:100%;padding:11px;margin-top:6px;box-sizing:border-box;">
                <small style="display:block;margin-top:5px;color:#64748b;">
                    Kosongkan nominal untuk mereset biaya instalasi pelanggan.
                </small>
            </div>

            <div style="margin-bottom:12px;">
                <label>Tanggal Instalasi</label>
                <input type="date" name="tanggal_instalasi"
                    style="width:100%;padding:11px;margin-top:6px;box-sizing:border-box;">
            </div>

            <div style="margin-bottom:12px;">
                <label>Status Pembayaran</label>
                <select name="status_bayar" required
                    style="width:100%;padding:11px;margin-top:6px;">
                    <option value="Belum Lunas">Belum Lunas</option>
                    <option value="Lunas">Lunas</option>
                </select>
            </div>

            <div style="margin-bottom:12px;">
                <label>Tanggal Pembayaran</label>
                <input type="date" name="tanggal_bayar"
                    style="width:100%;padding:11px;margin-top:6px;box-sizing:border-box;">
            </div>

            <div style="margin-bottom:18px;">
                <label>Keterangan</label>
                <input type="text" name="keterangan"
                    style="width:100%;padding:11px;margin-top:6px;box-sizing:border-box;">
            </div>

            <div style="display:flex;gap:10px;">
                <button type="submit"
                    style="flex:1;padding:12px;background:#16a085;color:white;border:0;border-radius:7px;cursor:pointer;">
                    <i class="fas fa-save"></i> Simpan Perubahan
                </button>

                <button type="button"
                    onclick="tutupEditBiayaInstalasi()"
                    style="padding:12px 18px;background:#7f8c8d;color:white;border:0;border-radius:7px;cursor:pointer;">
                    Batal
                </button>
            </div>
        </form>
    </div>
</div>
<!-- AKHIR POPUP EDIT -->


<div id="panel-data-aktif" style="overflow-x:auto;">
<div id="toolbar-biaya-instalasi" style="display:grid;grid-template-columns:minmax(0,87fr) minmax(0,13fr);align-items:center;min-width:1320px;margin:20px 0 14px;">
    <h3 id="judul-daftar-biaya-instalasi" style="margin:0;font-size:21px;font-weight:700;color:#2c3e50;display:inline-flex;align-items:center;gap:8px;white-space:nowrap;">
        <i class="fas fa-list"></i> Daftar Biaya Instalasi
    </h3>
    <div class="search-box" style="width:300px;min-width:0;box-sizing:border-box;justify-self:end;">
        <i class="fas fa-search"></i>
        <input type="text" id="search-biaya-instalasi" placeholder="Cari pelanggan / alamat..." aria-label="Cari pelanggan atau alamat">
    </div>
</div>
    <table class="biaya-instalasi-data-table" style="width:100%;border-collapse:collapse;min-width:750px;">
            <thead>
                
<tr style="background:#3498db;color:white;">
    <th style="padding:12px;">No.</th>
    <th style="padding:12px;">ID Pelanggan</th>
    <th style="padding:12px;">Pelanggan</th>
    <th style="padding:12px;">Nominal</th>
    <th style="padding:12px;">Tanggal Instalasi</th>
    <th style="padding:12px;">Status</th>
    <th style="padding:12px;">Tanggal Bayar</th>
    <th style="padding:12px;">Keterangan</th>
    <th style="padding:12px;">Aksi</th>
</tr>
            </thead>
            <tbody id="daftar-biaya-instalasi">
                <tr>
                    <td colspan="9" style="padding:15px;text-align:center;">
                        Memuat data...
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
    <div id="pagination-biaya-instalasi"
         style="display:flex;justify-content:center;align-items:center;gap:7px;flex-wrap:wrap;margin:18px 0 8px;">
    </div>
    <div id="info-pagination-biaya-instalasi"
         style="text-align:center;color:#64748b;font-size:13px;margin-bottom:15px;">
    </div>
    <!-- TABEL RIWAYAT TERHAPUS -->
<div id="panel-riwayat-biaya" style="display:none;margin-top:20px;">
    <h3>Riwayat Biaya Instalasi Terhapus</h3>

    <div style="overflow-x:auto;">
        <table style="width:100%;border-collapse:collapse;min-width:750px;">
            <thead>
                <tr style="background:#3498db;color:white;">
                    <th style="padding:12px;">No.</th>
                    <th style="padding:12px;">Pelanggan</th>
                    <th style="padding:12px;">Nominal</th>
                    <th style="padding:12px;">Tanggal Instalasi</th>
                    <th style="padding:12px;">Tanggal Dihapus</th>
                    <th style="padding:12px;">Sisa Hari</th>
                    <th style="padding:12px;">Aksi</th>
                </tr>
            </thead>
            <tbody id="daftar-riwayat-biaya">
                <tr>
                    <td colspan="7" style="padding:15px;text-align:center;">
                        Belum ada data riwayat.
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
<!-- AKHIR TABEL RIWAYAT TERHAPUS -->
</section>
<!-- AKHIR BAGIAN BIAYA INSTALASI -->

        <!-- Modal untuk Menampilkan Pesan (Khusus Salam) -->
        <div id="message-modal" style="display:none;">
            <div class="backdrop" onclick="closeMessageModal()"></div>
            <div class="modal-box">
                <div class="modal-header">
                    <div class="modal-title">Pesan Tagihan WhatsApp</div>
                    <button class="modal-close" onclick="closeMessageModal()"><i class="fas fa-times"></i></button>
                </div>
                <div style="padding: 20px; overflow-y: auto; flex: 1;">
                    <div id="message-content"></div>
                    <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-top: 15px;">
                        <button onclick="copyMessageToClipboard(event)" style="flex: 1; padding: 12px; background: #27ae60; color: white; border: none; border-radius: 6px; cursor: pointer; font-weight: 600; font-size: 14px;">
                            Salin ke Clipboard
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Modal logic (unchanged)
        function createEditModalIfNeeded() { if (document.getElementById('edit-modal')) return; const modal = document.createElement('div'); modal.id = 'edit-modal'; modal.innerHTML = `<div class="backdrop"></div><div class="modal-box"><div class="modal-header"><div class="modal-title">Edit Tagihan</div><button class="modal-close" onclick="closeEditModal()"><i class="fas fa-times"></i></button></div><iframe id="edit-iframe" class="modal-iframe" src="about:blank"></iframe></div>`; modal.querySelector('.backdrop').addEventListener('click', closeEditModal); document.body.appendChild(modal); document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeEditModal(); }); }
        function openEditModal(id, periode = currentPeriode, historyId = 0) { createEditModalIfNeeded(); const modal = document.getElementById('edit-modal'); const iframe = document.getElementById('edit-iframe'); iframe.src = `edit_salam.php?id=${id}&periode=${encodeURIComponent(periode)}&history_id=${historyId}&modal=1`; modal.classList.add('open'); }
        function closeEditModal() { const modal = document.getElementById('edit-modal'); if (!modal) return; modal.classList.remove('open'); setTimeout(() => { document.getElementById('edit-iframe').src = 'about:blank'; loadData(currentPage, currentSearch, currentFilter); loadStats(); }, 320); }
        window.addEventListener('message', (e) => { try { const data = JSON.parse(e.data); if (data && data.action === 'close') closeEditModal(); } catch (err) {} });
        
        // Menampilkan modal detail perubahan paket pelanggan (Upgrade / Downgrade)
        function showPaketDetail(info) {
            if (!info) return;
            const isUp = info.jenis === 'Upgrade';
            const isDown = info.jenis === 'Downgrade';
            const badgeColor = isUp ? '#27ae60' : (isDown ? '#e67e22' : '#2980b9');
            const badgeBg = isUp ? '#e8f8f5' : (isDown ? '#fef5e7' : '#ebf5fb');
            const badgeBorder = isUp ? '#a3e4d7' : (isDown ? '#fad7a0' : '#aed6f1');
            const icon = isUp ? '↑' : (isDown ? '↓' : '↔');
            const jenisLabel = info.jenis;

            Swal.fire({
                title: `<div class="billing-detail-heading">
                    <span class="billing-detail-pill" style="background:${badgeBg};color:${badgeColor};border-color:${badgeBorder};">
                        <span aria-hidden="true">${icon}</span><span>${jenisLabel}</span>
                    </span>
                    <span class="billing-detail-heading-title">Detail Perubahan Paket</span>
                </div>`,
                html: `
                    <div style="text-align:left;font-size:13.5px;line-height:1.7;color:#333;margin-top:10px;">
                        <table style="width:100%;border-collapse:collapse;">
                            <tr style="border-bottom:1px solid #eee;"><td style="padding:7px 0;color:#7f8c8d;width:38%;">Pelanggan:</td><td style="padding:7px 0;font-weight:600;">${info.nama} <span style="font-size:12px;color:#95a5a6;">(${info.id_pelanggan || '-'})</span></td></tr>
                            <tr style="border-bottom:1px solid #eee;"><td style="padding:7px 0;color:#7f8c8d;">Paket Sebelumnya:</td><td style="padding:7px 0;font-weight:600;">${info.paket_lama || '-'} <span style="color:#7f8c8d;font-weight:normal;">(${info.tarif_lama})</span></td></tr>
                            <tr style="border-bottom:1px solid #eee;"><td style="padding:7px 0;color:#7f8c8d;">Paket Baru:</td><td style="padding:7px 0;font-weight:600;color:${badgeColor};">${info.paket_baru || '-'} <span style="font-weight:normal;">(${info.tarif_baru})</span></td></tr>
                            <tr style="border-bottom:1px solid #eee;"><td style="padding:7px 0;color:#7f8c8d;">Selisih Nominal:</td><td style="padding:7px 0;font-weight:700;color:${badgeColor};">${info.selisih}</td></tr>
                            <tr style="border-bottom:1px solid #eee;"><td style="padding:7px 0;color:#7f8c8d;">Tanggal Efektif:</td><td style="padding:7px 0;font-weight:600;">${info.tanggal_efektif}</td></tr>
                            <tr style="border-bottom:1px solid #eee;"><td style="padding:7px 0;color:#7f8c8d;">Alasan / Catatan:</td><td style="padding:7px 0;">${info.alasan}</td></tr>
                            <tr><td style="padding:7px 0;color:#7f8c8d;">Dicatat Oleh:</td><td style="padding:7px 0;color:#555;">${info.admin}</td></tr>
                        </table>
                    </div>
                `,
                confirmButtonText: 'Tutup',
                confirmButtonColor: '#3498db'
            });
        }

        // Menampilkan modal detail potongan diskon pelanggan
        function showDiskonDetail(info) {
            if (!info) return;
            Swal.fire({
                title: `<div class="billing-detail-heading">
                    <span class="billing-detail-pill" style="background:#f4ecf7;color:#6c3483;border-color:#d2b4de;">
                        <i class="fas fa-tag" aria-hidden="true"></i><span>Diskon Tagihan</span>
                    </span>
                    <span class="billing-detail-heading-title">Detail Potongan Diskon</span>
                </div>`,
                html: `
                    <div style="text-align:left;font-size:13.5px;line-height:1.7;color:#333;margin-top:10px;">
                        <div style="background:#fdfefe;border:1px solid #ebedef;border-radius:8px;padding:10px 14px;margin-bottom:12px;font-size:12.5px;color:#555;">
                            <i class="fas fa-info-circle" style="color:#8e44ad;margin-right:6px;"></i>
                            <strong>Catatan Diskon:</strong> Diskon mengurangi tagihan periode ini dan dicatat terpisah dari Upgrade/Downgrade.
                        </div>
                        <table style="width:100%;border-collapse:collapse;">
                            <tr style="border-bottom:1px solid #eee;"><td style="padding:7px 0;color:#7f8c8d;width:40%;">Pelanggan:</td><td style="padding:7px 0;font-weight:600;">${info.nama} <span style="font-size:12px;color:#95a5a6;">(${info.id_pelanggan || '-'})</span></td></tr>
                            <tr style="border-bottom:1px solid #eee;"><td style="padding:7px 0;color:#7f8c8d;">Periode Tagihan:</td><td style="padding:7px 0;font-weight:600;">${info.periode}</td></tr>
                            <tr style="border-bottom:1px solid #eee;"><td style="padding:7px 0;color:#7f8c8d;">Tarif Paket Normal:</td><td style="padding:7px 0;font-weight:600;">${info.tarif_normal}</td></tr>
                            <tr style="border-bottom:1px solid #eee;"><td style="padding:7px 0;color:#7f8c8d;">Potongan Diskon:</td><td style="padding:7px 0;font-weight:700;color:#8e44ad;">-${info.nominal_diskon}</td></tr>
                            <tr style="border-bottom:1px solid #eee;"><td style="padding:7px 0;color:#7f8c8d;">Tagihan Setelah Diskon:</td><td style="padding:7px 0;font-weight:700;color:#27ae60;">${info.tarif_setelah}</td></tr>
                            <tr style="border-bottom:1px solid #eee;"><td style="padding:7px 0;color:#7f8c8d;">Catatan Billing:</td><td style="padding:7px 0;font-style:italic;color:#333;">${info.keterangan}</td></tr>
                            <tr><td style="padding:7px 0;color:#7f8c8d;">Sumber Data:</td><td style="padding:7px 0;color:#555;">${info.admin}</td></tr>
                        </table>
                    </div>
                `,
                confirmButtonText: 'Tutup',
                confirmButtonColor: '#8e44ad'
            });
        }
        
        // --- SCRIPT UTAMA DIMODIFIKASI ---
        // PINDAH TAB BIAYA INSTALASI
        // FUNGSI PINDAH TAB BIAYA INSTALASI
function tampilkanTabBiaya(tab) {
    const panelAktif = document.getElementById('panel-data-aktif');
    const panelRiwayat = document.getElementById('panel-riwayat-biaya');

    if (!panelAktif || !panelRiwayat) {
        console.error('Panel Biaya Instalasi tidak ditemukan.');
        return;
    }

    if (tab === 'riwayat') {
        panelAktif.style.display = 'none';
        panelRiwayat.style.display = 'block';

        document.getElementById('btn-data-aktif').style.background = '#7f8c8d';
        document.getElementById('btn-riwayat-biaya').style.background = '#3498db';

        muatRiwayatBiaya();
    } else {
        panelAktif.style.display = 'block';
        panelRiwayat.style.display = 'none';

        document.getElementById('btn-data-aktif').style.background = '#3498db';
        document.getElementById('btn-riwayat-biaya').style.background = '#7f8c8d';

        muatBiayaInstalasi();
    }
}

// MEMUAT DATA RIWAYAT BIAYA INSTALASI
function muatRiwayatBiaya() {
    const tbody = document.getElementById('daftar-riwayat-biaya');

    tbody.innerHTML = `
        <tr>
            <td colspan="7" style="padding:15px;text-align:center;">
                Memuat riwayat...
            </td>
        </tr>
    `;

    fetch('api_biaya_instalasi_samiran.php?riwayat=1')
        .then(response => response.json())
        .then(result => {
            if (!result.success || !Array.isArray(result.data) || result.data.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="7" style="padding:15px;text-align:center;">
                            Belum ada data riwayat terhapus.
                        </td>
                    </tr>
                `;
                return;
            }
            
       

            tbody.innerHTML = result.data.map((item, index) => `
                <tr style="border-bottom:1px solid #ddd;">
                    <td style="padding:12px;text-align:center;">${index + 1}</td>
                    <td style="padding:12px;">${item.nama ?? '-'}</td>
                    <td style="padding:12px;">Rp ${Number(item.nominal).toLocaleString('id-ID')}</td>
                    <td style="padding:12px;">${item.tanggal_instalasi ?? '-'}</td>
                    <td style="padding:12px;">${item.deleted_at ?? '-'}</td>
                    <td style="padding:12px;text-align:center;">${item.sisa_hari} hari</td>
                    <td style="padding:12px;text-align:center;">
                        <button type="button"
                            onclick="pulihkanBiayaInstalasi(${Number(item.id)})"
                            style="background:#16a085;color:white;border:none;padding:8px 12px;border-radius:5px;cursor:pointer;">
                            Pulihkan
                        </button>
                    </td>
                </tr>
            `).join('');
        })
        .catch(error => {
            console.error(error);
            tbody.innerHTML = `
                <tr>
                    <td colspan="7" style="padding:15px;text-align:center;color:red;">
                        Gagal mengambil riwayat terhapus.
                    </td>
                </tr>
            `;
        });
}
// Penutup muatRiwayatBiaya

// FUNGSI PULIHKAN BIAYA INSTALASI
window.pulihkanBiayaInstalasi = async function(id) {
    const konfirmasi = await Swal.fire({
        title: 'Pulihkan Data?',
        text: 'Data akan dikembalikan ke daftar aktif.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Ya, Pulihkan',
        cancelButtonText: 'Batal'
    });

    if (!konfirmasi.isConfirmed) return;

    const formData = new FormData();
    formData.append('action', 'pulihkan');
    formData.append('id', id);

    try {
        const response = await fetch(apiBiayaInstalasi, {
            method: 'POST',
            body: formData
        });

        const data = await response.json();

        if (!data.success) {
            throw new Error(data.message || 'Gagal memulihkan data.');
        }

        await Swal.fire('Berhasil!', data.message, 'success');

        await muatRiwayatBiaya();
        await muatBiayaInstalasi();

    } catch (error) {
        console.error(error);
        Swal.fire('Gagal!', error.message, 'error');
    }
};
        let currentPage = 1;
        const itemsPerPage = 10;
        let currentSearch = "";
        let currentFilter = "all"; // Filter status
        let currentWilayah = "all"; // Khusus Super Admin
        let currentPeriode = <?= json_encode(date('Y-m')); ?>; // Periode tagihan yang sedang dikelola
        let arrearsTarget = null;
        let arrearsPopover = null;
        let arrearsAnchor = null;
        let billingRequest = 0;
        let billingSearchTimeout;

        function closeArrearsPopover(restoreFocus = false) {
            if (!arrearsPopover) return;
            arrearsPopover.remove();
            arrearsAnchor.setAttribute('aria-expanded', 'false');
            arrearsAnchor.removeAttribute('aria-controls');
            if (restoreFocus) arrearsAnchor.focus();
            arrearsPopover = null;
            arrearsAnchor = null;
        }

        function positionArrearsPopover() {
            if (!arrearsPopover) return;
            const viewport = window.visualViewport;
            const left = viewport?.offsetLeft ?? 0;
            const top = viewport?.offsetTop ?? 0;
            const right = left + (viewport?.width ?? document.documentElement.clientWidth);
            const bottom = top + (viewport?.height ?? document.documentElement.clientHeight);
            const anchor = arrearsAnchor.getBoundingClientRect();
            const gap = 6;
            const margin = 8;
            arrearsPopover.style.maxWidth = `${Math.max(0, right - left - 2 * margin)}px`;
            const below = bottom - anchor.bottom - gap - margin;
            const above = anchor.top - top - gap - margin;
            const desiredHeight = Math.min(240, arrearsPopover.scrollHeight + 2);
            const placeBelow = below >= desiredHeight || below >= above;
            arrearsPopover.style.maxHeight = `${Math.max(0, Math.min(240, placeBelow ? below : above))}px`;
            const box = arrearsPopover.getBoundingClientRect();
            arrearsPopover.style.left = `${Math.max(left + margin, Math.min(anchor.left, right - box.width - margin))}px`;
            arrearsPopover.style.top = `${placeBelow ? anchor.bottom + gap : anchor.top - box.height - gap}px`;
        }

        function openArrearsPeriod(item) {
            const [year, month] = item.dataset.period.split('-');
            const yearSelect = document.getElementById('periode-tahun');
            const monthSelect = document.getElementById('periode-bulan');
            const search = document.getElementById('search');
            clearTimeout(billingSearchTimeout);
            search.value = arrearsAnchor.dataset.search;
            currentSearch = search.value;
            arrearsTarget = { customer: arrearsAnchor.dataset.customer, history: item.dataset.history, reveal: true };
            closeArrearsPopover(true);
            yearSelect.value = year;
            syncPeriodFromSelectors(false);
            if (year !== '2025') monthSelect.value = month;
            syncPeriodFromSelectors(false);
            const wilayah = document.getElementById('wilayah-filter');
            if (wilayah) wilayah.value = 'all';
            currentWilayah = 'all';
            filterByStatus('all');
            loadStats();
        }

        document.addEventListener('click', event => {
            const trigger = event.target.closest('.arrears-toggle');
            if (trigger) {
                const wasOpen = trigger === arrearsAnchor;
                closeArrearsPopover();
                if (wasOpen) return;
                arrearsAnchor = trigger;
                arrearsPopover = document.createElement('div');
                arrearsPopover.id = 'billing-arrears-popover';
                arrearsPopover.className = 'arrears-popover';
                arrearsPopover.setAttribute('role', 'group');
                arrearsPopover.setAttribute('aria-label', 'Rincian tunggakan');
                arrearsPopover.append(trigger.parentElement.querySelector('.arrears-items').content.cloneNode(true));
                document.body.append(arrearsPopover);
                trigger.setAttribute('aria-expanded', 'true');
                trigger.setAttribute('aria-controls', arrearsPopover.id);
                positionArrearsPopover();
                arrearsPopover.querySelector('button').focus({ preventScroll: true });
            } else if (arrearsPopover?.contains(event.target)) {
                const item = event.target.closest('.arrears-item');
                if (item) openArrearsPeriod(item);
            } else {
                closeArrearsPopover();
            }
        });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && arrearsPopover) closeArrearsPopover(true);
        });
        window.addEventListener('resize', positionArrearsPopover);
        window.visualViewport?.addEventListener('resize', positionArrearsPopover);
        window.addEventListener('scroll', event => {
            if (event.target !== arrearsPopover) closeArrearsPopover();
        }, true);

        // Fungsi BARU untuk menangani filter
        function filterByStatus(status) {
            currentFilter = status;

            // Perbarui tampilan visual kartu yang aktif
            document.querySelectorAll('.stat-card').forEach(card => {
                card.classList.remove('active-filter');
            });
            document.querySelector(`.stat-card[data-filter="${status}"]`).classList.add('active-filter');

            currentPage = 1; // Selalu kembali ke halaman 1 saat filter diubah
            loadData(currentPage, currentSearch, currentFilter);
        }

        function loadStats() {
            // Statistik lama tetap memakai endpoint lama.
            fetch(`get_stats_salam.php?wilayah=${encodeURIComponent(currentWilayah)}&periode=${encodeURIComponent(currentPeriode)}`)
                .then(response => response.json())
                .then(data => {
                    document.getElementById('total-pelanggan').innerText = data.total_pelanggan;
                    document.getElementById('tagihan-lunas').innerText = data.lunas_bulan_ini;
                    document.getElementById('tagihan-belum-lunas').innerText = data.belum_lunas_bulan_ini;
                    const totalDiskonEl = document.getElementById('total-diskon');
                    if (totalDiskonEl) totalDiskonEl.innerText = data.total_diskon ?? 0;
                })
                .catch(err => console.error('Error loading payment stats:', err));

            // Statistik Aktif/Tidak Aktif dipisahkan agar get_stats_salam.php lama tidak perlu diganti.
            fetch(`get_status_pelanggan_stats_salam.php?wilayah=${encodeURIComponent(currentWilayah)}`)
                .then(response => response.json())
                .then(data => {
                    if (!data.success) {
                        throw new Error(data.message || 'Statistik status pelanggan gagal dimuat.');
                    }

                    document.getElementById('pelanggan-aktif').innerText = data.pelanggan_aktif;
                    document.getElementById('pelanggan-tidak-aktif').innerText = data.pelanggan_tidak_aktif;
                })
                .catch(err => {
                    console.error('Error loading customer status stats:', err);
                    document.getElementById('pelanggan-aktif').innerText = '-';
                    document.getElementById('pelanggan-tidak-aktif').innerText = '-';
                });
        }

        // Fungsi loadData DIMODIFIKASI untuk menyertakan parameter filter
        function loadData(page, search = "", filter = "all") {
            closeArrearsPopover();
            const request = ++billingRequest;
            if (search !== currentSearch) arrearsTarget = null;
            // remember current page so other actions (like closing edit modal) can reload the same page
            currentPage = page;
            currentSearch = search;
            currentFilter = filter;
            document.getElementById('table-container').innerHTML = `<div style="padding: 40px; text-align: center; color: var(--gray);"><i class="fas fa-spinner fa-spin fa-2x"></i></div>`;
            
            // Tambahkan parameter &filter= ke URL fetch
            const fetchUrl = `get_data_salam.php?page=${page}&limit=${itemsPerPage}&search=${encodeURIComponent(search)}&filter=${encodeURIComponent(filter)}&wilayah=${encodeURIComponent(currentWilayah)}&periode=${encodeURIComponent(currentPeriode)}`;

            const exact = arrearsTarget
                ? `&pelanggan_id=${encodeURIComponent(arrearsTarget.customer)}&history_id=${encodeURIComponent(arrearsTarget.history)}`
                : '';
            fetch(fetchUrl + exact)
                .then(response => response.json())
                .then(data => {
                    if (request !== billingRequest) return;
                    const table = document.getElementById('table-container');
                    table.innerHTML = data.table;
                    renderPagination(data.totalPages, page);
                    if (arrearsTarget?.reveal) {
                        arrearsTarget.reveal = false;
                        const row = table.querySelector('tbody tr');
                        if (row) {
                            row.tabIndex = -1;
                            row.focus({ preventScroll: true });
                            row.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                        }
                    }
                })
                .catch(err => {
                    if (request !== billingRequest) return;
                    document.getElementById('table-container').innerHTML = `<div style="padding: 40px; text-align: center; color: var(--danger);">Error memuat data.</div>`;
                });
        }
        
        function updateStatus(id, currentStatus, periode = currentPeriode, historyId = 0) {
            const newStatus = currentStatus === 'Lunas' ? 'Belum Lunas' : 'Lunas';
            Swal.fire({
                title: 'Konfirmasi Perubahan Status', text: `Anda yakin ingin mengubah status menjadi "${newStatus}"?`, icon: 'warning', showCancelButton: true,
                confirmButtonColor: '#3085d6', cancelButtonColor: '#d33', confirmButtonText: 'Ya, ubah!', cancelButtonText: 'Batal'
            }).then((result) => {
                if (result.isConfirmed) {
                    fetch('update_status_salam.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: id, status: newStatus, periode: periode, history_id: historyId }) })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire('Berhasil!', 'Status telah berhasil diperbarui.', 'success');
                            loadData(currentPage, currentSearch, currentFilter);
                            loadStats();
                        } else {
                            Swal.fire('Gagal!', 'Terjadi kesalahan saat memperbarui status.', 'error');
                        }
                    }).catch(err => { Swal.fire('Error!', 'Tidak dapat terhubung ke server.', 'error'); });
                }
            });
        }


        // Status Tidak Aktif menghentikan tagihan bulan berikutnya; aktivasi kembali mengisi periode jeda.
        function updateStatusPelanggan(id, currentStatus) {
            const newStatus = currentStatus === 'Aktif' ? 'Tidak Aktif' : 'Aktif';
            const statusMessage = newStatus === 'Tidak Aktif'
                ? 'Tagihan periode berjalan tetap tersimpan. Tagihan bulan berikutnya dihentikan; jika diaktifkan kembali, periode jeda akan dicatat sebagai tunggakan.'
                : 'Pelanggan akan ditagihkan kembali. Periode jeda yang belum tercatat akan dibuat sebagai tunggakan.';
            Swal.fire({
                title: 'Ubah Status Pelanggan?',
                text: `Status pelanggan akan menjadi "${newStatus}". ${statusMessage}`,
                icon: 'question', showCancelButton: true,
                confirmButtonColor: '#3085d6', cancelButtonColor: '#d33',
                confirmButtonText: 'Ya, ubah', cancelButtonText: 'Batal'
            }).then((result) => {
                if (!result.isConfirmed) return;
                fetch('update_pelanggan_status_salam.php', {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id: id, status_pelanggan: newStatus })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        Swal.fire('Berhasil', data.message || 'Status pelanggan diperbarui.', 'success');
                        loadData(currentPage, currentSearch, currentFilter);
                        loadStats();
                    } else {
                        Swal.fire('Gagal', data.message || 'Status pelanggan gagal diperbarui.', 'error');
                    }
                })
                .catch(() => Swal.fire('Error', 'Tidak dapat terhubung ke server.', 'error'));
            });
        }

        function renderPagination(totalPages, currentPage) {
            const paginationDiv = document.getElementById('pagination');
            paginationDiv.innerHTML = '';
            if (totalPages <= 1) return;

            const createButton = (text, page, isDisabled = false, isActive = false) => {
                const btn = document.createElement('button');
                btn.innerHTML = text;
                btn.disabled = isDisabled;
                if (isActive) btn.classList.add('active');
                btn.onclick = () => { loadData(page, currentSearch, currentFilter); };
                return btn;
            };

            // tombol prev
            paginationDiv.appendChild(createButton('<i class="fas fa-chevron-left"></i>', currentPage - 1, currentPage === 1));

            let maxVisible = 5; // jumlah angka yang ditampilkan di sekitar currentPage
            let start = Math.max(1, currentPage - Math.floor(maxVisible / 2));
            let end = Math.min(totalPages, start + maxVisible - 1);

            if (start > 1) {
                paginationDiv.appendChild(createButton(1, 1));
                if (start > 2) paginationDiv.appendChild(createButton('...', null, true));
            }

            for (let i = start; i <= end; i++) {
                paginationDiv.appendChild(createButton(i, i, false, i === currentPage));
            }

            if (end < totalPages) {
                if (end < totalPages - 1) paginationDiv.appendChild(createButton('...', null, true));
                paginationDiv.appendChild(createButton(totalPages, totalPages));
            }

            // tombol next
            paginationDiv.appendChild(createButton('<i class="fas fa-chevron-right"></i>', currentPage + 1, currentPage === totalPages));
        }

        function normaliseWhatsAppNumber(phoneNumber) {
            let number = String(phoneNumber || '').replace(/\D/g, '');

            // Terima nomor dengan format 08..., 8..., +62..., 62..., atau 0062...
            if (number.startsWith('00')) number = number.slice(2);
            if (number.startsWith('0')) {
                number = '62' + number.slice(1);
            } else if (number.startsWith('8')) {
                number = '62' + number;
            }

            // Nomor WhatsApp Indonesia harus diawali 62 dan memiliki jumlah digit wajar.
            return /^62\d{8,14}$/.test(number) ? number : '';
        }

        const dashboardBulanOptionsList = [
            { key: '01', label: 'Januari' },
            { key: '02', label: 'Februari' },
            { key: '03', label: 'Maret' },
            { key: '04', label: 'April' },
            { key: '05', label: 'Mei' },
            { key: '06', label: 'Juni' },
            { key: '07', label: 'Juli' },
            { key: '08', label: 'Agustus' },
            { key: '09', label: 'September' },
            { key: '10', label: 'Oktober' },
            { key: '11', label: 'November' },
            { key: '12', label: 'Desember' }
        ];

        let previousSelectedMonth = '<?= date('m'); ?>';

        function periodeLabelDashboard(periode) {
            const [tahun, bulan] = String(periode || '').split('-');
            if (tahun === '2025') {
                return 'Sisa Tagihan 2025';
            }
            const namaBulan = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
            return `${namaBulan[Number(bulan)] || bulan} ${tahun || ''}`.trim();
        }

        function syncPeriodFromSelectors(reload = true) {
            const bulan = document.getElementById('periode-bulan');
            const tahun = document.getElementById('periode-tahun');
            if (!bulan || !tahun) return;

            if (tahun.value === '2025') {
                if (bulan.value !== '12' && bulan.options.length > 1) {
                    previousSelectedMonth = bulan.value;
                }
                bulan.innerHTML = '<option value="12" selected>Sisa Tagihan 2025</option>';
            } else {
                if (bulan.options.length === 1 && bulan.options[0].text.includes('Sisa Tagihan')) {
                    const targetMonth = previousSelectedMonth || '<?= date('m'); ?>';
                    bulan.innerHTML = dashboardBulanOptionsList.map(b => 
                        `<option value="${b.key}" ${b.key === targetMonth ? 'selected' : ''}>${b.label}</option>`
                    ).join('');
                }
            }

            currentPeriode = `${tahun.value}-${bulan.value}`;
            if (tahun.value === '2025') {
                document.getElementById('label-lunas-periode').textContent = 'Lunas Sisa Tagihan 2025';
                document.getElementById('label-belum-lunas-periode').textContent = 'Belum Lunas Sisa Tagihan 2025';
            } else {
                document.getElementById('label-lunas-periode').textContent = `Lunas ${periodeLabelDashboard(currentPeriode)}`;
                document.getElementById('label-belum-lunas-periode').textContent = `Belum Lunas ${periodeLabelDashboard(currentPeriode)}`;
            }
            if (reload) {
                if (arrearsTarget) arrearsTarget.history = 0;
                currentPage = 1;
                loadData(currentPage, currentSearch, currentFilter);
                loadStats();
            }
        }

        function openWhatsAppTagihan(nomor, pesan) {
            const wa = normaliseWhatsAppNumber(nomor);
            if (!wa) {
                Swal.fire({icon:'error',title:'Nomor WhatsApp tidak valid',text:'Isi nomor pelanggan terlebih dahulu.'});
                return;
            }
            window.open('https://wa.me/' + wa + '?text=' + encodeURIComponent(pesan), '_blank');
        }

        function openTagihanChoice(button) {
            const wa = button.dataset.wa || '';
            const pesanPeriode = decodeURIComponent(button.dataset.currentMessage || '');
            const pesanTunggakan = decodeURIComponent(button.dataset.arrearsMessage || '');
            const pesanGabungan = decodeURIComponent(button.dataset.combinedMessage || '');
            const jumlahTunggakan = Number(button.dataset.arrearsCount || 0);
            const nominalTunggakan = Number(button.dataset.arrearsTotal || 0);
            const nominalPeriode = Number(button.dataset.periodTotal || 0);
            const nominalGabungan = Number(button.dataset.combinedTotal || 0);
            const periodeIniBelum = button.dataset.currentUnpaid === '1';
            const labelPeriode = button.dataset.periodLabel || periodeLabelDashboard(currentPeriode);
            const rupiah = nominal => 'Rp ' + Number(nominal || 0).toLocaleString('id-ID');

            if (jumlahTunggakan > 0 && periodeIniBelum) {
                Swal.fire({
                    title:'Pilih Tagihan WhatsApp',
                    html:`<div style="text-align:left;line-height:1.6">
                        <label style="display:block;padding:10px;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:8px;cursor:pointer">
                            <input type="radio" name="tagihan-scope" value="tunggakan"> <b>Tunggakan periode sebelumnya</b><br>
                            <span style="margin-left:22px;color:#64748b">${jumlahTunggakan} periode · ${rupiah(nominalTunggakan)}</span>
                        </label>
                        <label style="display:block;padding:10px;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:8px;cursor:pointer">
                            <input type="radio" name="tagihan-scope" value="periode" checked> <b>Tagihan periode ${labelPeriode}</b><br>
                            <span style="margin-left:22px;color:#64748b">${rupiah(nominalPeriode)}</span>
                        </label>
                        <label style="display:block;padding:10px;border:1px solid #e2e8f0;border-radius:8px;cursor:pointer">
                            <input type="radio" name="tagihan-scope" value="gabungan"> <b>Tunggakan + periode ${labelPeriode}</b><br>
                            <span style="margin-left:22px;color:#64748b">Total ${rupiah(nominalGabungan)}</span>
                        </label>
                    </div>`,
                    showCancelButton:true, confirmButtonText:'Lanjut WhatsApp', cancelButtonText:'Batal',
                    preConfirm:() => document.querySelector('input[name="tagihan-scope"]:checked')?.value || 'periode'
                }).then(r => {
                    if (!r.isConfirmed) return;
                    const pesan = r.value === 'tunggakan' ? pesanTunggakan : (r.value === 'gabungan' ? pesanGabungan : pesanPeriode);
                    openWhatsAppTagihan(wa, pesan);
                });
                return;
            }

            if (jumlahTunggakan > 0) {
                Swal.fire({
                    title:'Tunggakan Periode Sebelumnya',
                    html:`Pelanggan masih memiliki <b>${jumlahTunggakan} periode</b> tunggakan sebelumnya dengan total <b>${rupiah(nominalTunggakan)}</b>.`,
                    icon:'info', showCancelButton:true,
                    confirmButtonText:'Kirim Tunggakan', cancelButtonText:'Batal'
                }).then(r => { if (r.isConfirmed) openWhatsAppTagihan(wa, pesanTunggakan); });
                return;
            }

            if (periodeIniBelum) {
                openWhatsAppTagihan(wa, pesanPeriode);
                return;
            }
            Swal.fire({icon:'info',title:'Tidak ada tagihan tertunggak',text:'Pelanggan ini tidak memiliki tagihan belum lunas pada periode sebelumnya atau periode yang dipilih.'});
        }

        function sendReceipt(id, tujuan, currentStatus, periode = currentPeriode, historyId = 0) {
            const nomorWhatsApp = normaliseWhatsAppNumber(tujuan);
            if (!nomorWhatsApp) {
                Swal.fire({icon:'error', title:'Nomor WhatsApp tidak valid', text:'Isi nomor pelanggan dengan format 08xxxxxxxxxx atau 62xxxxxxxxxx terlebih dahulu.'});
                return;
            }
            const textKonfirmasi = currentStatus === 'Lunas'
                ? 'Kirim ulang resi pembayaran ke chat WhatsApp pelanggan?'
                : 'Mengirim resi akan mengubah status tagihan ini menjadi LUNAS. Lanjutkan?';
            Swal.fire({
                title:'Konfirmasi Pengiriman Resi', text:textKonfirmasi, icon:'question', showCancelButton:true,
                confirmButtonColor:'#27ae60', cancelButtonColor:'#d33',
                confirmButtonText: currentStatus === 'Lunas' ? 'Ya, Kirim Resi' : 'Ya, Kirim & LUNASKAN!',
                cancelButtonText:'Batal'
            }).then((result) => {
                if (!result.isConfirmed) return;
                const whatsappWindow = window.open('', '_blank');
                if (whatsappWindow) {
                    whatsappWindow.document.write('<!doctype html><html><head><title>Membuka WhatsApp</title></head><body style="font-family:Arial,sans-serif;padding:24px">Membuka chat WhatsApp pelanggan...</body></html>');
                    whatsappWindow.document.close();
                }
                fetch('update_status_salam.php', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({id:id,status:'Lunas',periode:periode,history_id:historyId})})
                    .then(r => r.json())
                    .then(data => {
                        if (!data.success) throw new Error(data.message || 'Status gagal diperbarui.');
                        const pesan = data.receipt.pesan;
                        const url = 'https://wa.me/' + nomorWhatsApp + '?text=' + encodeURIComponent(pesan);
                        if (whatsappWindow && !whatsappWindow.closed) whatsappWindow.location.href = url;
                        else window.open(url, '_blank');
                        Swal.fire({icon:'success',title:'Berhasil!',text:'Status Lunas tersimpan dan chat WhatsApp pelanggan dibuka.',timer:2200,showConfirmButton:false});
                        loadData(currentPage,currentSearch,currentFilter); loadStats();
                    })
                    .catch(err => {
                        if (whatsappWindow && !whatsappWindow.closed) whatsappWindow.close();
                        Swal.fire('Gagal', err.message || 'Tidak dapat mengirim resi.', 'error');
                    });
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('search');
            searchInput.addEventListener('input', function() {
                clearTimeout(billingSearchTimeout);
                billingSearchTimeout = setTimeout(() => {
                    currentPage = 1;
                    arrearsTarget = null;
                    loadData(currentPage, searchInput.value.trim(), currentFilter);
                }, 300);
            });
            const periodeBulan = document.getElementById('periode-bulan');
            const periodeTahun = document.getElementById('periode-tahun');
            const defaultBulan = <?= json_encode($dashboardCurrentMonth); ?>;
            const defaultTahun = <?= json_encode((string) $dashboardCurrentYear); ?>;

            if (periodeBulan) {
                periodeBulan.value = defaultBulan;
                periodeBulan.addEventListener('change', () => syncPeriodFromSelectors(true));
            }
            if (periodeTahun) {
                periodeTahun.value = defaultTahun;
                periodeTahun.addEventListener('change', () => syncPeriodFromSelectors(true));
            }
            syncPeriodFromSelectors(false);

            const wilayahSelect = document.getElementById('wilayah-filter');
            if (wilayahSelect) {
                wilayahSelect.addEventListener('change', function() {
                    currentWilayah = this.value || 'all';
                    currentPage = 1;
                    loadData(currentPage, currentSearch, currentFilter);
                    loadStats();
                });
                loadWilayahFilterOptions().finally(() => {
                    loadData(currentPage, currentSearch, currentFilter);
                    loadStats();
                });
            } else {
                loadData(currentPage, currentSearch, currentFilter);
                loadStats();
            }
            document.querySelector('.stat-card[data-filter="all"]').classList.add('active-filter');
        });

        function confirmLogout(event) {
            event.preventDefault(); // Mencegah link berpindah halaman secara langsung

            Swal.fire({
                title: 'Konfirmasi Logout',
                text: "Anda yakin ingin keluar?",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'Ya, Logout!',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (result.isConfirmed) {
                    // Jika pengguna menekan "Ya", arahkan ke halaman logout
                    window.location.href = 'logout.php';
                }
            });
        }

        function confirmDelete(id, periode, target) {
            const confirmMsg = target === 'riwayat'
                ? 'Hapus tagihan periode ' + periode + ' dari riwayat?'
                : 'Hapus pelanggan ini beserta tagihan yang belum dibayar? Penghapusan bersifat permanen.';
            Swal.fire({
                title: 'Hapus data?',
                text: confirmMsg,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, Hapus',
                cancelButtonText: 'Batal',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
                    fetch('delete_salam.php', {
                        method: 'POST',
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: new URLSearchParams({
                            id: String(id),
                            periode: String(periode || ''),
                            target: target,
                            csrf_token: <?= json_encode($_SESSION['csrf_hapus_pelanggan'] ?? ''); ?>,
                            confirmed: '1'
                        }).toString()
                    })
                        .then(async res => {
                            const text = await res.text();
                            let data;
                            try {
                                data = JSON.parse(text);
                            } catch (error) {
                                throw new Error('Respons hapus dari server tidak valid.');
                            }
                            if (!res.ok || !data.success) {
                                throw new Error(data.message || 'Data pelanggan gagal dihapus.');
                            }
                            return data;
                        })
                        .then(data => {
                            Swal.fire('Terhapus', data.message, 'success');
                            // refresh table and stats using current pagination/search/filter
                            if (typeof loadData === 'function') loadData(currentPage, currentSearch, currentFilter);
                            if (typeof loadStats === 'function') loadStats();
                        }).catch(error => {
                            Swal.fire('Gagal', error.message || 'Terjadi kesalahan jaringan.', 'error');
                        });
                }
            });
        }

                // Fungsi untuk membuka dan menutup modal tambah data
        const ALAMAT_SALAM_DEFAULTS = <?= json_encode($alamatWilayahResmi, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

        function escapeOptionValue(value) {
            return String(value || '')
                .replace(/&/g, '&amp;')
                .replace(/"/g, '&quot;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
        }

        function renderAlamatOptions(items) {
            const datalist = document.getElementById('alamat-salam-options');
            if (!datalist) return;

            const seen = new Set();
            const merged = [];
            [...ALAMAT_SALAM_DEFAULTS, ...(Array.isArray(items) ? items : [])].forEach(item => {
                const value = String(item || '').trim();
                if (!value || value.toLowerCase() === 'semua' || value.toLowerCase() === 'semua alamat') return;
                const key = value.toLowerCase().replace(/\s+/g, ' ');
                if (seen.has(key)) return;
                seen.add(key);
                merged.push(value);
            });

            datalist.innerHTML = merged.map(item => `<option value="${escapeOptionValue(item)}"></option>`).join('');
        }

        function loadAlamatSuggestions() {
            renderAlamatOptions(ALAMAT_SALAM_DEFAULTS);
            fetch('get_alamat_salam.php')
                .then(response => response.json())
                .then(data => {
                    const items = Array.isArray(data.alamat) ? data.alamat : [];
                    renderAlamatOptions(items);
                })
                .catch(() => renderAlamatOptions(ALAMAT_SALAM_DEFAULTS));
        }

        function loadWilayahFilterOptions() {
            const select = document.getElementById('wilayah-filter');
            if (!select) return Promise.resolve();
            const previous = currentWilayah;
            return fetch('get_alamat_salam.php')
                .then(response => response.json())
                .then(data => {
                    const items = Array.isArray(data.alamat) ? data.alamat : [];
                    const options = ['<option value="all">Semua Wilayah</option>'];
                    const seen = new Set();
                    items.forEach(item => {
                        const value = String(item || '').trim();
                        const key = value.toLowerCase().replace(/\s+/g, '');
                        if (!value || seen.has(key)) return;
                        seen.add(key);
                        options.push(`<option value="${escapeOptionValue(value)}">${escapeOptionValue(value)}</option>`);
                    });
                    select.innerHTML = options.join('');
                    const exists = [...select.options].some(option => option.value === previous);
                    currentWilayah = exists ? previous : 'all';
                    select.value = currentWilayah;
                });
        }

        function switchAddCustomerMode(mode) {
            const manualPanel = document.getElementById('manual-add-panel');
            const importPanel = document.getElementById('import-add-panel');
            const manualTab = document.getElementById('tab-add-manual');
            const importTab = document.getElementById('tab-add-import');

            if (!manualPanel || !importPanel || !manualTab || !importTab) return;

            const importMode = mode === 'import';

            manualPanel.style.display = importMode ? 'none' : 'block';
            importPanel.style.display = importMode ? 'block' : 'none';

            manualTab.style.background = importMode ? 'transparent' : '#3498db';
            manualTab.style.color = importMode ? '#52606d' : '#fff';

            importTab.style.background = importMode ? '#1f9d55' : 'transparent';
            importTab.style.color = importMode ? '#fff' : '#52606d';
        }

        function openAddModal() {
            // Reset form setiap kali dibuka
            document.getElementById('add-customer-form').reset();

            const importForm = document.getElementById('import-customer-form');
            if (importForm) importForm.reset();

            switchAddCustomerMode('manual');
            const alamatInput = document.querySelector('#add-customer-form [name="alamat"]');
            if (alamatInput && alamatInput.readOnly) alamatInput.value = <?= json_encode(salamWilayahLogin(), JSON_UNESCAPED_UNICODE); ?>;
            loadAlamatSuggestions();
            const modal = document.getElementById('add-modal');
            modal.style.display = 'flex';
            // Gunakan timeout agar transisi CSS berjalan
            setTimeout(() => modal.classList.add('open'), 10);
        }

        function closeAddModal() {
            const modal = document.getElementById('add-modal');
            modal.classList.remove('open');
            // Sembunyikan elemen setelah transisi selesai
            setTimeout(() => modal.style.display = 'none', 320);
        }

        function closeAddModalImmediately() {
            const modal = document.getElementById('add-modal');
            if (!modal) return;

            modal.classList.remove('open');
            modal.style.display = 'none';
        }

        function escapeImportMessage(value) {
            return String(value || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function showImportFailure(message, details) {
            const errorDetails = Array.isArray(details) ? details.filter(Boolean) : [];
            closeAddModalImmediately();

            let html = `<div style="text-align:left;white-space:normal;">${escapeImportMessage(message || 'Tidak dapat memproses file Excel.')}</div>`;
            if (errorDetails.length > 0) {
                html += '<ol style="text-align:left;margin:14px 0 0;padding-left:22px;max-height:260px;overflow:auto;">'
                    + errorDetails.slice(0, 40).map(item => `<li style="margin-bottom:6px;">${escapeImportMessage(item)}</li>`).join('')
                    + '</ol>';
            }

            return Swal.fire({
                icon: 'error',
                title: 'Import gagal',
                html: html,
                confirmButtonText: 'OK'
            });
        }

        // ===== FUNGSI-FUNGSI UNTUK MODAL PESAN (Khusus Salam) =====
        let currentMessageData = {
            pesan: ''
        };

        // Event listener untuk tombol "Kirim Tagihan" - buka modal pesan
        document.addEventListener('click', function(e) {
            const button = e.target.closest('.kirim-tagihan-btn');
            if (button) {
                e.preventDefault();
                const pesan = button.getAttribute('data-pesan');
                
                if (pesan) {
                    currentMessageData.pesan = pesan;
                    openMessageModal(pesan);
                }
            }
        });

        function openMessageModal(pesan) {
            const modal = document.getElementById('message-modal');
            const messageContent = document.getElementById('message-content');

            if (!modal || !messageContent) {
                Swal.fire('Error', 'Elemen modal tidak ditemukan', 'error');
                return;
            }

            currentMessageText = pesan; // SIMPAN PESAN
            messageContent.textContent = pesan;

            modal.style.display = 'flex';
            setTimeout(() => modal.classList.add('open'), 10);
        }

        function closeMessageModal() {
            const modal = document.getElementById('message-modal');
            if (!modal) return;
            modal.classList.remove('open');
            setTimeout(() => {
                modal.style.display = 'none';
            }, 320);
        }

        function fallbackCopyText(text) {
            const textarea = document.createElement('textarea');
            textarea.value = text;
            textarea.style.position = 'fixed';
            textarea.style.opacity = '0';
            textarea.style.left = '-9999px'; // Tambahkan ini untuk pastikan tidak terlihat
            textarea.style.top = '0';
            textarea.setAttribute('readonly', ''); // Tambahkan readonly
            document.body.appendChild(textarea);

            // Pilih teks dengan lebih hati-hati
            textarea.select();
            textarea.setSelectionRange(0, 99999); // Untuk mobile devices

            try {
                const successful = document.execCommand('copy');
                if (!successful) {
                    throw new Error('Copy command failed');
                }
            } catch (err) {
                console.error('Fallback copy gagal', err);
                return false;
            } finally {
                document.body.removeChild(textarea);
            }
            return true;
        }

        function copyMessageToClipboard(e) {
            // Cegah event bubbling jika perlu
            e.preventDefault();
            e.stopPropagation();
            
            const button = e.target.closest('button');
            if (!button) return;
            
            const originalHTML = button.innerHTML;
            const buttonText = button.querySelector('.button-text') || button;

            // Cek apakah currentMessageText ada dan valid
            if (!currentMessageText || typeof currentMessageText !== 'string' || currentMessageText.trim() === '') {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: 'Pesan kosong atau tidak valid'
                });
                return;
            }

            // Simpan text yang akan dicopy
            const textToCopy = currentMessageText.trim();

            // Tampilkan loading state
            if (buttonText.textContent) {
                buttonText.textContent = 'Menyalin...';
            }
            button.disabled = true;

            // Fungsi untuk reset button state
            const resetButton = () => {
                if (buttonText.textContent) {
                    buttonText.textContent = originalHTML;
                }
                button.disabled = false;
            };

            // Fungsi untuk menampilkan sukses
            const showSuccess = () => {
                if (buttonText.textContent) {
                    buttonText.textContent = '✓ Disalin!';
                }
                
                // Reset setelah 2 detik
                setTimeout(() => {
                    resetButton();
                }, 2000);
                
                // Tampilkan notifikasi sukses (opsional)
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil!',
                    text: 'Pesan telah disalin ke clipboard',
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 2000,
                    timerProgressBar: true
                });
            };

            // Fungsi untuk menangani error
            const handleError = (error) => {
                console.error('Gagal menyalin:', error);
                resetButton();
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal',
                    text: 'Tidak dapat menyalin pesan. Silakan coba lagi.'
                });
            };

            // Coba Clipboard API modern (hanya di HTTPS)
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(textToCopy)
                    .then(() => {
                        showSuccess();
                    })
                    .catch((err) => {
                        console.warn('Clipboard API gagal, mencoba fallback:', err);
                        // Coba fallback method
                        if (fallbackCopyText(textToCopy)) {
                            showSuccess();
                        } else {
                            handleError(err);
                        }
                    });
            } else {
                // Gunakan fallback method untuk HTTP atau browser lama
                if (fallbackCopyText(textToCopy)) {
                    showSuccess();
                } else {
                    handleError(new Error('Fallback method failed'));
                }
            }
        }

        // Tambahkan juga listener yang lebih baik
        document.addEventListener('DOMContentLoaded', function() {
            // Pastikan semua button dengan class copy-button mendapatkan event listener
            const copyButtons = document.querySelectorAll('.copy-button');
            copyButtons.forEach(button => {
                // Hapus listener lama jika ada
                button.removeEventListener('click', copyMessageToClipboard);
                // Tambah listener baru
                button.addEventListener('click', copyMessageToClipboard);
            });
        });
        // Event listener untuk menangani submit form tambah pelanggan
        document.getElementById('add-customer-form').addEventListener('submit', function(event) {
            event.preventDefault(); // Mencegah form submit cara biasa

            this.elements.paket.value = this.elements.paket.value.trim();
            if (!this.elements.paket.reportValidity()) return;

            const formData = new FormData(this);
            const submitButton = this.querySelector('button[type="submit"]');
            submitButton.disabled = true;
            submitButton.innerHTML = 'Menyimpan...';

            fetch('add_data_salam.php', {
                method: 'POST',
                body: formData
            })
            .then(async response => {
                const text = await response.text();
                let data = null;
                try { data = JSON.parse(text); } catch(e) { data = null; }
                if (!response.ok) {
                    const msg = data && data.message ? data.message : (text || 'Terjadi kesalahan server');
                    throw new Error(msg);
                }
                return data;
            })
            .then(data => {
                if (data && data.success) {
                    Swal.fire('Berhasil!', data.message || 'Data pelanggan baru telah ditambahkan.', 'success');
                    closeAddModal();
                    loadData(1, '', currentFilter); // Muat ulang data ke halaman pertama
                    loadStats(); // Muat ulang statistik
                    loadWilayahFilterOptions();
                } else {
                    Swal.fire('Gagal!', data && data.message ? data.message : 'Terjadi kesalahan.', 'error');
                }
            })
            .catch(error => {
                Swal.fire('Error!', error.message || 'Tidak dapat terhubung ke server.', 'error');
            })
            .finally(() => {
                submitButton.disabled = false;
                submitButton.innerHTML = 'Simpan';
            });
        });

        const importCustomerForm = document.getElementById('import-customer-form');

        if (importCustomerForm) {
            importCustomerForm.addEventListener('submit', function(event) {
                event.preventDefault();

                const fileInput = this.querySelector('input[name="file_import"]');

                if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
                    Swal.fire('Belum ada file', 'Pilih file Excel .xlsx terlebih dahulu.', 'warning');
                    return;
                }

                const submitButton = this.querySelector('button[type="submit"]');
                const originalHtml = submitButton.innerHTML;

                submitButton.disabled = true;
                submitButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Mengimpor...';

                const formData = new FormData(this);

                fetch('import_pelanggan_salam.php', {
                    method: 'POST',
                    body: formData
                })
                .then(async response => {
                    const text = await response.text();
                    let data = null;

                    try {
                        data = JSON.parse(text);
                    } catch (e) {
                        data = null;
                    }

                    if (!response.ok) {
                        const message = data && data.message
                            ? data.message
                            : (text || 'Terjadi kesalahan server saat import.');
                        const importError = new Error(message);
                        importError.details = data && Array.isArray(data.errors) ? data.errors : [];
                        importError.totals = data;
                        throw importError;
                    }

                    return data;
                })
                .then(data => {
                    if (!data || !data.success) {
                        const importError = new Error(
                            data && data.message
                                ? data.message
                                : 'Import gagal.'
                        );
                        importError.details = data && Array.isArray(data.errors) ? data.errors : [];
                        throw importError;
                    }

                    const errors = Array.isArray(data.errors) ? data.errors : [];
                    const importedCustomers = Number(data.imported || 0);
                    const importedHistory = Number(data.history_imported || 0);

                    let detail =
                        `${data.message || 'Import selesai.'}` +
                        `\nPelanggan berhasil: ${importedCustomers}` +
                        `\nRiwayat berhasil: ${importedHistory}` +
                        `\nPelanggan dilewati: ${Number(data.skipped || 0)}` +
                        `\nRiwayat dilewati: ${Number(data.history_skipped || 0)}` +
                        `\nPelanggan gagal: ${Number(data.failed || 0)}` +
                        `\nRiwayat gagal: ${Number(data.history_failed || 0)}`;

                    if (errors.length > 0) {
                        detail += '\n\nCatatan:\n- ' + errors.slice(0, 10).join('\n- ');

                        if (errors.length > 10) {
                            detail += `\n- dan ${errors.length - 10} catatan lainnya`;
                        }
                    }

                    Swal.fire({
                        icon: Number(data.failed || 0) + Number(data.history_failed || 0) > 0 ? 'warning' : 'success',
                        title: 'Import Excel Selesai',
                        text: detail
                    });

                    if (importedCustomers > 0 || importedHistory > 0) {
                        this.reset();
                        closeAddModal();
                        currentPage = 1;
                        loadData(1, '', currentFilter);
                        loadStats();
                        loadWilayahFilterOptions();
                    }
                })
                .catch(error => {
                    const totals = error.totals;
                    const jumlahGagal = totals && (Number(totals.failed || 0) + Number(totals.history_failed || 0));
                    showImportFailure(
                        (error.message || 'Tidak dapat memproses file Excel.') +
                            (jumlahGagal ? ' Pelanggan gagal ' + Number(totals.failed || 0) +
                                ', riwayat gagal ' + Number(totals.history_failed || 0) + '.' : ''),
                        error.details || []
                    );
                })
                .finally(() => {
                    submitButton.disabled = false;
                    submitButton.innerHTML = originalHtml;
                });
            });
        }
    </script>


<script>
/* Menyesuaikan label kartu mobile dengan kolom tabel yang sedang tampil. */
(function () {
    function pasangLabelKartuMobile() {
        var table = document.querySelector('#table-container .modern-table');
        if (!table) return;

        var headers = Array.prototype.slice.call(table.querySelectorAll('thead th')).map(function (th) {
            return (th.textContent || '').replace(/\s+/g, ' ').trim();
        });

        var rows = table.querySelectorAll('tbody tr');
        Array.prototype.forEach.call(rows, function (tr) {
            var tds = Array.prototype.filter.call(tr.children, function (child) {
                return child && child.tagName === 'TD';
            });

            if (tds.length === 1 && tds[0].hasAttribute('colspan')) return;

            tds.forEach(function (td, index) {
                td.setAttribute('data-label', headers[index] || '');
            });
        });
    }

    function mulaiLabelKartuMobile() {
        pasangLabelKartuMobile();
        var container = document.getElementById('table-container');
        if (!container || container.dataset.mobileCardObserver === '1') return;

        var observer = new MutationObserver(function () {
            pasangLabelKartuMobile();
        });
        observer.observe(container, { childList: true, subtree: true });
        container.dataset.mobileCardObserver = '1';
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', mulaiLabelKartuMobile);
    } else {
        mulaiLabelKartuMobile();
    }
})();
</script>

<script>
const apiBiayaInstalasi = 'api_biaya_instalasi_samiran.php';

function formatRupiahInstalasi(angka) {
    return 'Rp ' + Number(angka || 0).toLocaleString('id-ID');
}

function escapeInstalasi(teks) {
    return String(teks ?? '').replace(/[&<>"']/g, function (karakter) {
        return {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[karakter];
    });
}

window.bukaImportBiayaInstalasi = function() {
    const form = document.getElementById('form-import-biaya-instalasi');
    if (!form) return;

    form.reset();
    document.getElementById('hasil-pratinjau-biaya').style.display = 'none';
    document.getElementById('btn-simpan-import-biaya').style.display = 'none';
    window.pratinjauDataBiayaInstalasi = null;
    document.getElementById('modal-import-biaya-instalasi').style.display = 'flex';
};

window.tutupImportBiayaInstalasi = function() {
    const modal = document.getElementById('modal-import-biaya-instalasi');
    if (modal) modal.style.display = 'none';
};

function tampilkanPratinjauImportBiaya(data) {
    const summary = data.summary;
    const container = document.getElementById('hasil-pratinjau-biaya');
    const rows = Array.isArray(data.preview) ? data.preview : [];
    const errors = Array.isArray(data.errors) ? data.errors : [];

    let html = `
        <div style="padding:14px;background:#f3f8fc;border:1px solid #dce8f3;border-radius:8px;">
            <strong>Ringkasan pratinjau</strong>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:7px;margin-top:8px;">
                <span>Baris data: ${Number(summary.total_rows) || 0}</span>
                <span>Siap diproses: ${Number(summary.ready) || 0}</span>
                <span>Data baru: ${Number(summary.new) || 0}</span>
                <span>Data diperbarui: ${Number(summary.update) || 0}</span>
                <span>Tanpa nominal (dilewati): ${Number(summary.skipped_no_nominal) || 0}</span>
                <span>Baris bermasalah: ${Number(summary.invalid) || 0}</span>
            </div>
        </div>`;

    if (Number(summary.name_mismatches) > 0) {
        html += `<p style="color:#9a6700;">${Number(summary.name_mismatches)} nama di file berbeda dari database. Pencocokan tetap menggunakan ID Pelanggan.</p>`;
    }

    if (rows.length) {
        html += `
            <div style="overflow-x:auto;margin-top:12px;">
                <table style="width:100%;border-collapse:collapse;min-width:560px;">
                    <thead><tr style="background:#e8eef5;text-align:left;">
                        <th style="padding:8px;">ID Pelanggan</th>
                        <th style="padding:8px;">Pelanggan</th>
                        <th style="padding:8px;">Nominal</th>
                        <th style="padding:8px;">Status</th>
                        <th style="padding:8px;">Proses</th>
                    </tr></thead><tbody>`;
        rows.forEach(function(row) {
            const name = row.nama_database || row.nama_file || '-';
            const mismatch = row.nama_tidak_cocok
                ? `<small style="display:block;color:#9a6700;">Nama file: ${escapeInstalasi(row.nama_file)}</small>`
                : '';
            html += `
                <tr style="border-bottom:1px solid #e5eaf0;">
                    <td style="padding:8px;">${escapeInstalasi(row.id_pelanggan)}</td>
                    <td style="padding:8px;">${escapeInstalasi(name)}${mismatch}</td>
                    <td style="padding:8px;">${escapeInstalasi(formatRupiahInstalasi(row.nominal))}</td>
                    <td style="padding:8px;">${escapeInstalasi(row.status_bayar)}</td>
                    <td style="padding:8px;">${escapeInstalasi(row.action)}</td>
                </tr>`;
        });
        html += '</tbody></table></div>';
        if (Number(summary.ready) > rows.length) {
            html += `<small>Menampilkan ${rows.length} dari ${Number(summary.ready)} baris yang siap diproses.</small>`;
        }
    }

    if (errors.length) {
        html += `<details style="margin-top:12px;"><summary style="cursor:pointer;color:#b42318;">Lihat ${Number(summary.invalid) || errors.length} baris bermasalah</summary><ul style="max-height:180px;overflow:auto;padding-left:22px;">`;
        errors.forEach(function(error) {
            html += `<li>${escapeInstalasi(error)}</li>`;
        });
        html += '</ul></details>';
    }

    container.innerHTML = html;
    container.style.display = 'block';
    document.getElementById('btn-simpan-import-biaya').style.display =
        Number(summary.ready) > 0 ? 'inline-flex' : 'none';
    window.pratinjauDataBiayaInstalasi = data;
}

window.pratinjauImportBiayaInstalasi = async function() {
    const form = document.getElementById('form-import-biaya-instalasi');
    const fileInput = document.getElementById('file-import-biaya');
    const button = document.getElementById('btn-pratinjau-biaya');

    if (!fileInput || !fileInput.files.length) {
        await Swal.fire('Pilih file', 'Pilih file Excel .xlsx terlebih dahulu.', 'warning');
        return;
    }

    button.disabled = true;
    button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memeriksa...';
    try {
        const formData = new FormData(form);
        formData.set('action', 'preview');
        const response = await fetch('import_biaya_instalasi_samiran.php', {
            method: 'POST',
            body: formData
        });
        const result = await response.json();

        if (!response.ok || !result.success) {
            throw new Error(result.message || 'Gagal memeriksa file Excel.');
        }

        tampilkanPratinjauImportBiaya(result.data);
    } catch (error) {
        await Swal.fire('Pratinjau gagal', error.message, 'error');
    } finally {
        button.disabled = false;
        button.innerHTML = '<i class="fas fa-magnifying-glass"></i> Pratinjau';
    }
};

window.simpanImportBiayaInstalasi = async function() {
    const form = document.getElementById('form-import-biaya-instalasi');
    const preview = window.pratinjauDataBiayaInstalasi;
    if (!preview || !Number(preview.summary.ready)) {
        await Swal.fire('Pratinjau belum tersedia', 'Lakukan pratinjau file terlebih dahulu.', 'warning');
        return;
    }

    const confirmation = await Swal.fire({
        title: 'Simpan data biaya instalasi?',
        text: `${preview.summary.ready} baris valid akan dibuat atau diperbarui. Baris tanpa nominal dan baris bermasalah tidak akan diimpor.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Ya, simpan',
        cancelButtonText: 'Batal'
    });
    if (!confirmation.isConfirmed) return;

    const button = document.getElementById('btn-simpan-import-biaya');
    button.disabled = true;
    button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan...';
    try {
        const formData = new FormData(form);
        formData.set('action', 'import');
        const response = await fetch('import_biaya_instalasi_samiran.php', {
            method: 'POST',
            body: formData
        });
        const result = await response.json();

        if (!response.ok || !result.success) {
            throw new Error(result.message || 'Gagal menyimpan data import.');
        }

        window.tutupImportBiayaInstalasi();
        await muatBiayaInstalasi();
        await Swal.fire({
            title: 'Import selesai',
            text: result.message,
            icon: result.data.summary.invalid > 0 ? 'warning' : 'success'
        });
    } catch (error) {
        await Swal.fire('Import gagal', error.message, 'error');
    } finally {
        button.disabled = false;
        button.innerHTML = '<i class="fas fa-check"></i> Simpan Data';
    }
};

const fileImportBiayaInput = document.getElementById('file-import-biaya');
if (fileImportBiayaInput) {
    fileImportBiayaInput.addEventListener('change', function() {
        window.pratinjauDataBiayaInstalasi = null;
        document.getElementById('hasil-pratinjau-biaya').style.display = 'none';
        document.getElementById('btn-simpan-import-biaya').style.display = 'none';
    });
}

let halamanBiayaInstalasi = 1;
const jumlahPerHalamanBiayaInstalasi = 10;

function renderPaginationBiayaInstalasi(totalData) {
    const wadah = document.getElementById('pagination-biaya-instalasi');
    const info = document.getElementById('info-pagination-biaya-instalasi');
    const totalHalaman = Math.max(1, Math.ceil(totalData / jumlahPerHalamanBiayaInstalasi));

    if (halamanBiayaInstalasi > totalHalaman) halamanBiayaInstalasi = totalHalaman;
    if (halamanBiayaInstalasi < 1) halamanBiayaInstalasi = 1;

    if (!totalData) {
        wadah.innerHTML = '';
        const inputCari = document.getElementById('search-biaya-instalasi');
        info.textContent = inputCari && inputCari.value.trim()
            ? 'Pelanggan tidak ditemukan.'
            : 'Belum ada pelanggan untuk ditampilkan.';
        return;
    }

    const mulai = (halamanBiayaInstalasi - 1) * jumlahPerHalamanBiayaInstalasi + 1;
    const selesai = Math.min(halamanBiayaInstalasi * jumlahPerHalamanBiayaInstalasi, totalData);
    info.textContent = `Menampilkan ${mulai}-${selesai} dari ${totalData} pelanggan`;

    let tombol = `
        <button type="button" onclick="gantiHalamanBiayaInstalasi(${halamanBiayaInstalasi - 1})"
            ${halamanBiayaInstalasi === 1 ? 'disabled' : ''}
            style="padding:8px 12px;border:1px solid #dbe3ec;border-radius:6px;background:#fff;cursor:pointer;">
            &laquo;
        </button>`;

    let awal = Math.max(1, halamanBiayaInstalasi - 2);
    let akhir = Math.min(totalHalaman, awal + 4);
    awal = Math.max(1, akhir - 4);

    for (let nomor = awal; nomor <= akhir; nomor++) {
        tombol += `
            <button type="button" onclick="gantiHalamanBiayaInstalasi(${nomor})"
                style="min-width:36px;padding:8px 11px;border:1px solid ${nomor === halamanBiayaInstalasi ? '#3498db' : '#dbe3ec'};border-radius:6px;background:${nomor === halamanBiayaInstalasi ? '#3498db' : '#fff'};color:${nomor === halamanBiayaInstalasi ? '#fff' : '#334155'};font-weight:600;cursor:pointer;">
                ${nomor}
            </button>`;
    }

    tombol += `
        <button type="button" onclick="gantiHalamanBiayaInstalasi(${halamanBiayaInstalasi + 1})"
            ${halamanBiayaInstalasi === totalHalaman ? 'disabled' : ''}
            style="padding:8px 12px;border:1px solid #dbe3ec;border-radius:6px;background:#fff;cursor:pointer;">
            &raquo;
        </button>`;

    wadah.innerHTML = tombol;
}

window.gantiHalamanBiayaInstalasi = function(nomor) {
    const totalData = dataBiayaInstalasiTerfilter().length;
    const totalHalaman = Math.max(1, Math.ceil(totalData / jumlahPerHalamanBiayaInstalasi));
    halamanBiayaInstalasi = Math.min(Math.max(1, Number(nomor) || 1), totalHalaman);
    tampilkanHalamanBiayaInstalasi();
};

function dataBiayaInstalasiTerfilter() {
    const input = document.getElementById('search-biaya-instalasi');
    const kataKunci = input ? input.value.trim().toLowerCase() : '';

    return (window.dataBiayaInstalasi || []).filter(item => {
        const dataPelanggan = [item.nama, item.alamat, item.id_pelanggan]
            .map(nilai => String(nilai || '').toLowerCase())
            .join(' ');
        return dataPelanggan.includes(kataKunci);
    });
}

function tampilkanHalamanBiayaInstalasi() {
    const tbody = document.getElementById('daftar-biaya-instalasi');
    const semuaData = dataBiayaInstalasiTerfilter();
    const totalHalaman = Math.max(1, Math.ceil(semuaData.length / jumlahPerHalamanBiayaInstalasi));
    halamanBiayaInstalasi = Math.min(Math.max(1, halamanBiayaInstalasi), totalHalaman);
    const awal = (halamanBiayaInstalasi - 1) * jumlahPerHalamanBiayaInstalasi;
    const dataHalaman = semuaData.slice(awal, awal + jumlahPerHalamanBiayaInstalasi);

    if (!semuaData.length) {
        tbody.innerHTML = `
            <tr><td colspan="9" style="padding:15px;text-align:center;">
                ${window.dataBiayaInstalasi && window.dataBiayaInstalasi.length
                    ? 'Pelanggan tidak ditemukan.'
                    : 'Belum ada data pelanggan.'}
            </td></tr>`;
        renderPaginationBiayaInstalasi(0);
        return;
    }

    tbody.innerHTML = dataHalaman.map((item, index) => {
        const nomor = awal + index + 1;
        const sudahDiatur = Number(item.has_biaya) === 1 && item.id !== null;

        const nominal = sudahDiatur
            ? formatRupiahInstalasi(item.nominal)
            : '<span style="color:#94a3b8;">Belum diatur</span>';
        const status = sudahDiatur
            ? `<span style="display:inline-block;padding:5px 12px;border-radius:999px;font-size:12px;font-weight:700;color:#fff;background:${item.status_bayar === 'Lunas' ? '#27ae60' : '#f39c12'};white-space:nowrap;">${escapeInstalasi(item.status_bayar || 'Belum Lunas')}</span>`
            : '<span style="color:#94a3b8;">-</span>';
        const idPelangganBadge = item.id_pelanggan
            ? `<span style="display:inline-block;padding:5px 12px;border-radius:999px;background:#e9ecef;color:#2c3e50;font-weight:600;font-size:12px;line-height:1.2;white-space:nowrap;">${escapeInstalasi(item.id_pelanggan)}</span>`
            : '<span style="color:#94a3b8;">-</span>';
        const statusBayarAktif = item.status_bayar === 'Lunas' ? 'Lunas' : 'Belum Lunas';

        const aksi = sudahDiatur ? `
            <div style="display:inline-flex;align-items:center;justify-content:center;gap:4px;flex-wrap:nowrap;white-space:nowrap;">
                <button type="button" onclick="editBiayaInstalasi(${Number(item.id)})"
                    title="Edit data biaya instalasi"
                    style="background:#f39c12;color:white;border:none;border-radius:6px;padding:8px 10px;cursor:pointer;line-height:1;">
                    <i class="fas fa-edit"></i>
                </button>
                <select onchange="this.dataset.status = this.value; ubahStatusBiayaInstalasi(${Number(item.id)}, this.value)"
                    data-role="status-biaya"
                    data-status="${statusBayarAktif}"
                    style="padding:6px 8px;border:0;border-radius:6px;cursor:pointer;font-weight:700;font-size:12px;">
                    <option value="Belum Lunas" ${statusBayarAktif === 'Belum Lunas' ? 'selected' : ''}>Belum Lunas</option>
                    <option value="Lunas" ${statusBayarAktif === 'Lunas' ? 'selected' : ''}>Lunas</option>
                </select>
                <button type="button" onclick="hapusBiayaInstalasi(${Number(item.id)})"
                    title="Pindahkan ke riwayat terhapus"
                    style="background:#e74c3c;color:white;border:none;border-radius:6px;padding:8px 10px;cursor:pointer;line-height:1;">
                    <i class="fas fa-trash"></i>
                </button>
            </div>` : `
            <div style="display:inline-flex;align-items:center;justify-content:center;gap:4px;flex-wrap:nowrap;white-space:nowrap;">
                <button type="button" onclick="pilihPelangganInstalasi(${Number(item.pelanggan_id)})"
                    title="Isi biaya instalasi pelanggan"
                    style="background:#f39c12;color:white;border:none;border-radius:6px;padding:8px 10px;cursor:pointer;line-height:1;">
                    <i class="fas fa-edit"></i>
                </button>
                <select onchange="this.dataset.status = this.value; pilihPelangganInstalasi(${Number(item.pelanggan_id)}, this.value)"
                    data-role="status-biaya"
                    data-status="Belum Lunas"
                    style="padding:6px 8px;border:0;border-radius:6px;cursor:pointer;font-weight:700;font-size:12px;">
                    <option value="Belum Lunas" selected>Belum Lunas</option>
                    <option value="Lunas">Lunas</option>
                </select>
                <button type="button" onclick="Swal.fire('Info', 'Biaya instalasi pelanggan ini belum diatur.', 'info')"
                    title="Belum ada data biaya instalasi"
                    style="background:#e74c3c;color:white;border:none;border-radius:6px;padding:8px 10px;cursor:pointer;line-height:1;opacity:0.75;">
                    <i class="fas fa-trash"></i>
                </button>
            </div>`;

        return `
            <tr data-id="${item.id === null ? '' : Number(item.id)}" style="border-bottom:1px solid #eee;">
                <td style="padding:12px;text-align:center;">${nomor}</td>
                <td style="padding:12px;text-align:center;">
                    ${idPelangganBadge}
                </td>
                <td style="padding:12px;">
                    <span style="font-weight:600;">${escapeInstalasi(item.nama)}</span>
                </td>
                <td style="padding:12px;">${nominal}</td>
                <td style="padding:12px;">${escapeInstalasi(item.tanggal_instalasi || '-')}</td>
                <td class="status-bayar" style="padding:12px;">${status}</td>
                <td style="padding:12px;">${escapeInstalasi(item.tanggal_bayar || '-')}</td>
                <td style="padding:12px;">${escapeInstalasi(item.keterangan || '-')}</td>
                <td style="padding:12px;text-align:center;">${aksi}</td>
            </tr>`;
    }).join('');

    renderPaginationBiayaInstalasi(semuaData.length);
}

window.pilihPelangganInstalasi = function(pelangganId, statusDipilih = '') {
    const form = document.getElementById('form-biaya-instalasi');
    form.elements['pelanggan_id'].value = String(pelangganId);
    if (statusDipilih && form.elements['status_bayar']) {
        form.elements['status_bayar'].value = statusDipilih;
    }
    form.scrollIntoView({ behavior: 'smooth', block: 'center' });
    form.elements['nominal'].focus();
};

async function muatBiayaInstalasi() {
    const tbody = document.getElementById('daftar-biaya-instalasi');

    try {
        const response = await fetch(apiBiayaInstalasi, {
            method: 'GET',
            cache: 'no-store'
        });
        const hasil = await response.json();

        if (!hasil.success) {
            throw new Error(hasil.message || 'Gagal mengambil data.');
        }

        window.dataBiayaInstalasi = hasil.data || [];
        tampilkanHalamanBiayaInstalasi();

    } catch (error) {
        tbody.innerHTML = `
            <tr>
                <td colspan="9" style="padding:15px;text-align:center;color:red;">
                    ${escapeInstalasi(error.message)}
                </td>
            </tr>`;
        document.getElementById('pagination-biaya-instalasi').innerHTML = '';
        document.getElementById('info-pagination-biaya-instalasi').textContent = '';
    }
}

// MEMBUKA POPUP EDIT
window.editBiayaInstalasi = function(id) {
    const data = (window.dataBiayaInstalasi || []).find(
        item => Number(item.id) === Number(id)
    );

    if (!data) {
        Swal.fire('Gagal', 'Data biaya instalasi tidak ditemukan.', 'error');
        return;
    }

    const modal = document.getElementById('modal-edit-biaya-instalasi');
    const form = document.getElementById('form-edit-biaya-instalasi');

    form.elements['id'].value = data.id;
    form.elements['pelanggan_id'].value = data.pelanggan_id;
    document.getElementById('edit-nama-pelanggan').value = data.nama || '';
    document.getElementById('edit-id-pelanggan').value = data.id_pelanggan || '';
    form.elements['nominal'].value = data.nominal;
    form.elements['tanggal_instalasi'].value = data.tanggal_instalasi || '';
    form.elements['status_bayar'].value = data.status_bayar;
    form.elements['tanggal_bayar'].value = data.tanggal_bayar || '';
    form.elements['keterangan'].value = data.keterangan || '';

    modal.style.display = 'flex';
};

document.getElementById('edit-nama-pelanggan')
    .addEventListener('input', function() {
        const namaPelanggan = this.value.trim().toLocaleLowerCase();
        const opsiPelanggan = Array.from(
            document.getElementById('daftar-pelanggan-edit').options
        ).filter(option =>
            option.value.trim().toLocaleLowerCase() === namaPelanggan
        );

        if (opsiPelanggan.length === 1) {
            document.getElementById('edit-pelanggan-id').value =
                opsiPelanggan[0].dataset.pelangganId;
            document.getElementById('edit-id-pelanggan').value =
                opsiPelanggan[0].dataset.idPelanggan || '';
            return;
        }

        document.getElementById('edit-pelanggan-id').value = '';
        document.getElementById('edit-id-pelanggan').value = '';
    });

// MENUTUP POPUP EDIT
window.tutupEditBiayaInstalasi = function() {
    document.getElementById('modal-edit-biaya-instalasi').style.display = 'none';
};

// MENYIMPAN PERUBAHAN EDIT
document.getElementById('form-edit-biaya-instalasi')
    .addEventListener('submit', async function(event) {
        event.preventDefault();

        const form = this;
        if (!form.elements['pelanggan_id'].value) {
            await Swal.fire(
                'Nama pelanggan tidak dikenali',
                'Ketik nama pelanggan terdaftar secara lengkap.',
                'warning'
            );
            return;
        }

        const nominalKosong = form.elements['nominal'].value.trim() === '';
        if (nominalKosong) {
            const konfirmasiReset = await Swal.fire({
                title: 'Reset biaya instalasi?',
                text: 'Pengaturan biaya instalasi beserta status, tanggal, dan keterangannya akan direset. Data pelanggan tetap tersimpan.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, reset',
                cancelButtonText: 'Batal'
            });

            if (!konfirmasiReset.isConfirmed) return;
        }

        const formData = new FormData(form);
        formData.append('action', nominalKosong ? 'reset' : 'edit');

        try {
            const response = await fetch(apiBiayaInstalasi, {
                method: 'POST',
                body: formData
            });

            const hasil = await response.json();

            if (!hasil.success) {
                throw new Error(hasil.message || 'Gagal mengubah data.');
            }

            tutupEditBiayaInstalasi();

            await muatBiayaInstalasi();

            await Swal.fire(
                'Berhasil',
                hasil.message,
                'success'
            );

        } catch (error) {
            Swal.fire('Gagal', error.message, 'error');
        }
    });

document.getElementById('form-biaya-instalasi')
    .addEventListener('submit', async function(event) {
        event.preventDefault();

        const form = this;
        const formData = new FormData(form);
        formData.append('action', 'simpan');

        try {
            const response = await fetch(apiBiayaInstalasi, {
                method: 'POST',
                body: formData
            });

            const hasil = await response.json();

            if (!hasil.success) {
                throw new Error(hasil.message);
            }

            await Swal.fire('Berhasil', hasil.message, 'success');

            form.reset();
            await muatBiayaInstalasi();

        } catch (error) {
            Swal.fire('Gagal', error.message, 'error');
        }
    });

async function ubahStatusBiayaInstalasi(id, status) {
    console.log('Fungsi dipanggil:', id, status);
    console.log('Akan menampilkan konfirmasi pembayaran');
    const konfirmasi = await Swal.fire({
        title: 'Ubah status pembayaran?',
        text: 'Status akan diubah menjadi ' + status,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Ya, ubah',
    });
    console.log('Hasil konfirmasi:', konfirmasi.isConfirmed);

    if (!konfirmasi.isConfirmed) return;

    const formData = new FormData();
    formData.append('action', 'ubah_status');
    formData.append('id', id);
    formData.append('status_bayar', status);

    try {
        const response = await fetch(apiBiayaInstalasi, {
            method: 'POST',
            body: formData
        });

        const hasil = await response.json();

        if (!hasil.success) {
            throw new Error(hasil.message);
        }

        await muatBiayaInstalasi();
        Swal.fire('Berhasil', hasil.message, 'success');

    } catch (error) {
        Swal.fire('Gagal', error.message, 'error');
    }
}

async function hapusBiayaInstalasi(id) {
    console.log('Fungsi hapus dipanggil dengan ID:', id);
    const konfirmasi = await Swal.fire({
        title: 'Hapus biaya instalasi?',
        text: 'Data yang dihapus tidak dapat dikembalikan.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Ya, hapus',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#e74c3c'
    });

    if (!konfirmasi.isConfirmed) return;

    const formData = new FormData();
    formData.append('action', 'hapus');
    formData.append('id', id);

    try {
        const response = await fetch(apiBiayaInstalasi, {
            method: 'POST',
            body: formData
        });

        const hasil = await response.json();

        if (!hasil.success) {
            throw new Error(hasil.message);
        }

        await muatBiayaInstalasi();

        Swal.fire('Berhasil', hasil.message, 'success');

    } catch (error) {
        Swal.fire('Gagal', error.message, 'error');
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const inputCariBiayaInstalasi = document.getElementById('search-biaya-instalasi');
    let waktuTungguPencarian;

    inputCariBiayaInstalasi.addEventListener('input', function() {
        clearTimeout(waktuTungguPencarian);
        waktuTungguPencarian = setTimeout(function() {
            halamanBiayaInstalasi = 1;
            tampilkanHalamanBiayaInstalasi();
        }, 300);
    });

    muatBiayaInstalasi();
});
</script>

<script>
(() => {
    const ids = ['periode-bulan', 'periode-tahun'];
    const controls = [];
    let nextOptionId = 0;

    function refreshControl(control) {
        const { select, trigger, label, menu } = control;
        const selected = select.options[select.selectedIndex];
        const selectedText = selected ? selected.textContent.trim() : 'Pilih';
        label.textContent = selectedText;
        trigger.setAttribute('aria-label', `${select.getAttribute('aria-label') || 'Pilih periode'}: ${selectedText}`);
        control.activeIndex = Math.max(0, select.selectedIndex);

        menu.replaceChildren();
        Array.from(select.options).forEach((option, index) => {
            const item = document.createElement('div');
            item.className = 'period-select-option';
            item.id = `${menu.id}-option-${nextOptionId++}`;
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', option.selected ? 'true' : 'false');
            item.tabIndex = -1;
            item.textContent = option.textContent.trim();
            item.addEventListener('click', () => {
                select.value = option.value;
                select.dispatchEvent(new Event('change', { bubbles: true }));
                closeControl(control, true);
            });
            menu.appendChild(item);
        });
    }

    function refreshAll() {
        controls.forEach(refreshControl);
    }

    function closeControl(control, returnFocus = false) {
        control.menu.classList.remove('is-open');
        control.trigger.setAttribute('aria-expanded', 'false');
        if (returnFocus) control.trigger.focus();
    }

    function closeOpenControls() {
        controls.forEach(control => {
            if (control.menu.classList.contains('is-open')) closeControl(control);
        });
    }

    function positionMenu(control) {
        const rect = control.trigger.getBoundingClientRect();
        const viewportWidth = document.documentElement.clientWidth || window.innerWidth;
        const viewportHeight = window.visualViewport?.height || window.innerHeight;
        const edge = 8;
        const gap = 5;
        const width = Math.min(Math.max(rect.width, Math.min(140, viewportWidth - edge * 2)), viewportWidth - edge * 2);
        const left = Math.max(edge, Math.min(rect.left, viewportWidth - width - edge));
        const maxHeight = Math.min(320, viewportHeight - edge * 2);

        control.menu.style.width = `${width}px`;
        control.menu.style.left = `${left}px`;
        control.menu.style.maxHeight = `${maxHeight}px`;

        const desiredHeight = Math.min(control.menu.scrollHeight, maxHeight);
        const below = viewportHeight - rect.bottom - gap - edge;
        const above = rect.top - gap - edge;
        const openAbove = below < Math.min(desiredHeight, 180) && above > below;
        const available = Math.max(80, openAbove ? above : below);
        const height = Math.min(desiredHeight, available);
        const top = openAbove
            ? Math.max(edge, rect.top - gap - height)
            : Math.min(viewportHeight - height - edge, rect.bottom + gap);
        control.menu.style.top = `${top}px`;
    }

    function focusActiveOption(control) {
        const options = control.menu.querySelectorAll('[role="option"]');
        if (!options.length) return;
        control.activeIndex = Math.max(0, Math.min(control.activeIndex, options.length - 1));
        options[control.activeIndex].focus();
        options[control.activeIndex].scrollIntoView({ block: 'nearest' });
    }

    function openControl(control) {
        closeOpenControls();
        refreshControl(control);
        control.menu.classList.add('is-open');
        control.trigger.setAttribute('aria-expanded', 'true');
        positionMenu(control);
        focusActiveOption(control);
    }

    function enhanceSelect(select) {
        const wrapper = select.parentElement;
        const trigger = document.createElement('button');
        const label = document.createElement('span');
        const arrow = document.createElement('span');
        const menu = document.createElement('div');
        const control = { select, trigger, label, menu, activeIndex: 0 };

        select.classList.add('period-select-native');
        select.setAttribute('aria-hidden', 'true');
        select.tabIndex = -1;

        trigger.type = 'button';
        trigger.className = 'period-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.setAttribute('aria-controls', `${select.id}-options`);
        label.className = 'period-select-trigger-label';
        arrow.className = 'period-select-trigger-arrow';
        arrow.setAttribute('aria-hidden', 'true');
        arrow.textContent = '';
        trigger.append(label, arrow);

        menu.id = `${select.id}-options`;
        menu.className = 'period-select-menu';
        menu.setAttribute('role', 'listbox');
        menu.setAttribute('aria-label', select.getAttribute('aria-label') || 'Pilih periode');
        document.body.appendChild(menu);
        wrapper.appendChild(trigger);
        controls.push(control);

        trigger.addEventListener('click', () => {
            if (menu.classList.contains('is-open')) closeControl(control);
            else openControl(control);
        });
        trigger.addEventListener('keydown', event => {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                openControl(control);
            }
        });
        menu.addEventListener('keydown', event => {
            const options = menu.querySelectorAll('[role="option"]');
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                control.activeIndex = (control.activeIndex + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length;
                focusActiveOption(control);
            } else if (event.key === 'Home' || event.key === 'End') {
                event.preventDefault();
                control.activeIndex = event.key === 'Home' ? 0 : options.length - 1;
                focusActiveOption(control);
            } else if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                options[control.activeIndex]?.click();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                closeControl(control, true);
            } else if (event.key === 'Tab') {
                closeControl(control);
            }
        });
        select.addEventListener('change', refreshAll);
        refreshControl(control);
    }

    function init() {
        ids.forEach(id => {
            const select = document.getElementById(id);
            if (select && !select.dataset.customPeriodSelect) {
                select.dataset.customPeriodSelect = '1';
                enhanceSelect(select);
            }
        });
        refreshAll();
    }

    document.addEventListener('pointerdown', event => {
        controls.forEach(control => {
            if (control.menu.classList.contains('is-open')
                && !control.menu.contains(event.target)
                && !control.trigger.contains(event.target)) {
                closeControl(control);
            }
        });
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') closeOpenControls();
    });
    window.addEventListener('resize', closeOpenControls);
    window.addEventListener('scroll', closeOpenControls);

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
</script>

</body>
</html>
