<?php
// php tests/pembayaran_parsial.php [nama_database_sumber_skema]
// Hanya menyalin struktur. Semua data uji dibuat di database sementara.
if (PHP_SAPI !== 'cli') exit;
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$source = $argv[1] ?? 'samiran';
if (!preg_match('/^\w+$/D',$source)) exit(2);
$test = 'uji_cicilan_'.bin2hex(random_bytes(6));
$admin = new mysqli('localhost','root',getenv('MYSQL_PWD') ?: '');
$admin->query("CREATE DATABASE $test");
function cekBayar(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "OK $label\n";
}
try {
    $admin->select_db($test);
    foreach (['pelanggan_samiran','tagihan_samiran','diskon_pelanggan_samiran'] as $table) {
        $admin->query("CREATE TABLE $table LIKE $source.$table");
    }
    $admin->query(file_get_contents(__DIR__.'/../database/migrasi_pembayaran_parsial.sql'));
    $admin->query(file_get_contents(__DIR__.'/../database/migrasi_koreksi_pembayaran.sql'));
    putenv("BILLING_SAMIRAN_DB_NAME=$test");
    require __DIR__.'/../keuangan_bagihasil_helper.php';
    require __DIR__.'/../tagihan_periode_helper.php';
    require __DIR__.'/../analitik_helper.php';
    cekBayar($koneksi->query('SELECT DATABASE()')->fetch_row()[0] === $test, 'database terisolasi');
    $_SESSION = ['login'=>true,'role'=>'superadmin','username'=>'uji'];
    $koneksi->query("INSERT INTO pelanggan_samiran
        (id,nama,paket,alamat,waktu,langganan_selesai,tanggal_pasang,tagihan,status_bayar,status_pelanggan)
        VALUES (1,'Uji','Dasar','Samiran','2026-05-01','2026-05-31','2026-05-01',150000,'Belum Lunas','Aktif')");
    $koneksi->query("INSERT INTO tagihan_samiran
        (pelanggan_id,nama_snapshot,paket_snapshot,alamat_snapshot,periode,tanggal_jatuh_tempo,nominal_tagihan,status_bayar)
        VALUES (1,'Uji','Dasar','Samiran','2026-04-01','2026-04-30',150000,'Belum Lunas')");
    $ref = ['id'=>1,'periode'=>'2026-05'];
    $input = $ref + ['aksi'=>'bayar','nominal'=>50000,'sisa'=>150000,'dibayar'=>0,'token'=>bin2hex(random_bytes(32))];
    $koneksi->query("SET timestamp=UNIX_TIMESTAMP('2026-05-10 10:00:00')");
    $first = salamPembayaran($koneksi,$input,'Rina');
    cekBayar($first['status']==='Kurang Bayar' && $first['sisa']==100000,'cicilan pertama');
    cekBayar(array_sum(array_column(salamListTunggakanPelanggan($koneksi,1),'nominal'))==250000,'sisa April + Mei');
    foreach ([$input, array_replace($input,['sisa'=>100000,'dibayar'=>50000]),
        array_replace($input,['nominal'=>100001,'sisa'=>100000,'dibayar'=>50000,'token'=>$first['token']])] as $bad) {
        $blocked = false;
        try { salamPembayaran($koneksi,$bad,'Rina'); }
        catch (DomainException $e) { $blocked = true; }
        catch (mysqli_sql_exception $e) { $blocked = $e->getCode() === 1062; }
        cekBayar($blocked,'tolak saldo usang, token ganda atau kelebihan bayar');
    }
    cekBayar(salamGetPemasukanBillingPeriode($koneksi,'2026-05','2026-05')==50000,'setoran sebelum lunas');
    salamArsipkanTagihanSaatIni($koneksi,1);
    $koneksi->query("UPDATE pelanggan_samiran SET waktu='2026-06-01',langganan_selesai='2026-06-30',
        nominal_dibayar=NULL,tanggal_bayar=NULL WHERE id=1");
    $koneksi->query("SET timestamp=UNIX_TIMESTAMP('2026-06-12 10:00:00')");
    $paid = salamPembayaran($koneksi,array_replace($input,['nominal'=>100000,'sisa'=>100000,
        'dibayar'=>50000,'token'=>$first['token'],'history_id'=>2]),'Iza');
    cekBayar($paid['status']==='Lunas' && count($paid['riwayat'])===2 && $paid['riwayat'][0]['sisa']==100000,'pelunasan arsip dan resi awal');
    foreach (['05'=>50000,'06'=>100000] as $m=>$value) {
        $ym = '2026-'.$m;
        cekBayar(salamGetPemasukanBillingPeriode($koneksi,$ym,$ym)==$value,"setoran $ym");
        $range=['filter_tipe'=>'tanggal','tanggal_awal'=>$ym.'-01','tanggal_akhir'=>date('Y-m-t',strtotime($ym.'-01'))];
        $report=analitikBuild($koneksi,$ym,$ym,['is_all'=>true],$range);
        cekBayar($report['summary']['total_dibayar']==$value,"analitik $ym");
        if ($m==='05') cekBayar(analitikSisaTagihan($report['records'][0])==100000,'saldo pada akhir Mei');
    }
    $koneksi->query("UPDATE tagihan_samiran SET nominal_dibayar=150000,status_bayar='Lunas',
        tanggal_bayar='2026-04-15' WHERE id=1");
    cekBayar(salamGetPemasukanBillingPeriode($koneksi,'2026-04','2026-06')==300000,'data lama dan cicilan tidak terhitung ganda');
    $cancel = static function(array $data) use ($koneksi): array {
        $last = end($data['riwayat']);
        return salamPembayaran($koneksi,['id'=>1,'periode'=>$data['periode'],'aksi'=>'batal',
            'transaksi'=>$last['id'] ?? 0,'nominal'=>$last['nominal'],'tanggal'=>$last['tanggal_bayar'],
            'sisa'=>$data['sisa'],'dibayar'=>$data['dibayar']], 'Iza');
    };
    $partial = $cancel($paid);
    cekBayar($partial['status']==='Kurang Bayar' && $partial['sisa']==100000 &&
        $partial['riwayat'][0]['tanggal_bayar']==='2026-05-10 10:00:00','koreksi pelunasan mempertahankan cicilan Mei');
    cekBayar(salamGetPemasukanBillingPeriode($koneksi,'2026-06','2026-06')==0,'setoran Juni dikoreksi');
    try { $cancel($paid); throw new RuntimeException('koreksi ganda'); }
    catch (DomainException $e) { cekBayar(true,'tolak koreksi ganda'); }
    $unpaid = $cancel($partial);
    cekBayar($unpaid['status']==='Belum Bayar' && $unpaid['sisa']==150000,'koreksi satu-satunya cicilan');
    $old = salamPembayaran($koneksi,['id'=>1,'periode'=>'2026-04','aksi'=>'detail'],'Iza');
    cekBayar($cancel($old)['status']==='Belum Bayar','koreksi transaksi lama');
    cekBayar(salamGetPemasukanBillingPeriode($koneksi,'2026-04','2026-06')==0,'koreksi seluruh penerimaan');
    cekBayar($koneksi->query('SELECT COUNT(*) FROM pembatalan_pembayaran_samiran')->fetch_row()[0]==3,'jejak koreksi tersimpan');
    cekBayar(salamPembayaran($koneksi,array_replace($input,['token'=>bin2hex(random_bytes(32))]),'Iza')['dibayar']==50000,
        'pembayaran ulang setelah koreksi');
} finally {
    $admin->query("DROP DATABASE $test");
}
