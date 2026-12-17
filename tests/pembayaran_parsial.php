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
    $admin->query(file_get_contents(__DIR__.'/../database/migrasi_alokasi_pembayaran.sql'));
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
    $koneksi->query('UPDATE tagihan_samiran SET nominal_tagihan=50000 WHERE id=1');
    $gabung = $ref + ['aksi'=>'bayar','gabung'=>true,'nominal'=>150000,'token'=>bin2hex(random_bytes(32)),
        'alokasi'=>[
            ['periode'=>'2026-04','history_id'=>1,'sisa'=>50000,'dibayar'=>0,'nominal'=>50000],
            ['periode'=>'2026-05','history_id'=>0,'sisa'=>100000,'dibayar'=>50000,'nominal'=>100000]
        ]];
    $stale = $gabung;
    $stale['alokasi'][0]['sisa']=40000;
    try { salamPembayaran($koneksi,$stale,'Iza'); throw new RuntimeException('alokasi usang'); }
    catch (DomainException $e) { cekBayar(true,'tolak alokasi usang'); }
    $full = salamPembayaran($koneksi,$gabung,'Iza');
    $last = end($full['riwayat']);
    cekBayar($full['sisa']==0 && count($last['alokasi'])===2 && array_sum(array_column($last['alokasi'],'nominal'))==150000,
        'satu resi April 50 ribu dan Mei 100 ribu');
    cekBayar(salamGetPemasukanBillingPeriode($koneksi,'2026-06','2026-06')==200000,'setoran gabungan sesuai tanggal diterima');
    $void = $ref + ['aksi'=>'batal','transaksi'=>$last['id'],'resi_id'=>$last['alokasi'][0]['id'],
        'nominal'=>$last['nominal'],'tanggal'=>$last['tanggal_bayar'],'sisa'=>0,'dibayar'=>150000];
    $restored = salamPembayaran($koneksi,$void,'Iza');
    cekBayar($restored['sisa']==100000 && $restored['tunggakan'][0]['periode']==='2026-05','batal Mei saja');
    $april = salamPembayaran($koneksi,['id'=>1,'periode'=>'2026-04'],'Iza');
    cekBayar($april['status']==='Lunas' && count($april['riwayat'][0]['alokasi'])===1 &&
        salamGetPemasukanBillingPeriode($koneksi,'2026-06','2026-06')==100000,'April tetap lunas dan resi serta setoran dikoreksi');
    $cancel($april);
    $gabung['token']=bin2hex(random_bytes(32));
    $gabung['nominal']=120000;
    $gabung['alokasi'][1]['nominal']=70000;
    cekBayar(salamPembayaran($koneksi,$gabung,'Iza')['sisa']==30000,'FIFO menyisakan 30 ribu di Mei');
    $koneksi->query("UPDATE pelanggan_samiran SET tarif_langganan=150000 WHERE id=1");
    $koneksi->query("INSERT INTO tagihan_samiran
        (pelanggan_id,nama_snapshot,paket_snapshot,alamat_snapshot,periode,tanggal_jatuh_tempo,nominal_tagihan,status_bayar)
        VALUES (1,'Uji','Dasar','Samiran','2026-03-01','2026-03-31',50000,'Belum Lunas'),
               (1,'Uji','Dasar','Samiran','2026-02-01','2026-02-28',50000,'Belum Lunas')");
    $june = ['id'=>1,'periode'=>'2026-06','aksi'=>'detail'];
    $bills = salamPembayaran($koneksi,$june,'Iza')['tunggakan'];
    $march = $bills[1];
    $select = ['aksi'=>'bayar','nominal'=>50000,'token'=>bin2hex(random_bytes(32)),'gabung'=>true,
        'pilihan'=>['2026-03/'.$march['history_id']],'alokasi'=>[['periode'=>'2026-03','history_id'=>$march['history_id'],
        'sisa'=>50000,'dibayar'=>0,'nominal'=>50000]]] + $june;
    $result = salamPembayaran($koneksi,$select,'Iza');
    cekBayar(array_column($result['tunggakan'],'periode')===['2026-02','2026-05','2026-06'],'pilih Maret tanpa membayar Februari');
    $koneksi->query("INSERT INTO pelanggan_samiran
        (id,nama,paket,alamat,waktu,langganan_selesai,tanggal_pasang,tagihan,tarif_langganan,status_bayar,status_pelanggan)
        VALUES (2,'Uji2','Dasar','Samiran','2026-06-01','2026-06-30','2026-06-01',150000,150000,'Belum Lunas','Aktif')");
    $ref2=['id'=>2,'periode'=>'2026-06'];
    $opt=salamPembayaran($koneksi,$ref2,'Iza')['berikutnya'];
    cekBayar($opt['periode']==='2026-07' && $opt['nominal']==150000,'opsi bulan berikutnya');
    $advance = $ref2+['aksi'=>'bayar','nominal'=>200000,'token'=>bin2hex(random_bytes(32)),'muka'=>true,
        'alokasi'=>[['periode'=>'2026-06','history_id'=>0,'sisa'=>150000,'dibayar'=>0,'nominal'=>150000],
                    ['periode'=>'2026-07','history_id'=>0,'sisa'=>150000,'dibayar'=>0,'nominal'=>50000]]];
    $before=salamGetPemasukanBillingPeriode($koneksi,'2026-06','2026-06');
    $settled=salamPembayaran($koneksi,$advance,'Iza');
    cekBayar(!$settled['tunggakan'] && salamGetPemasukanBillingPeriode($koneksi,'2026-06','2026-06')==$before+200000,'uang muka diterima Juni tanpa tunggakan Juli');
    $last=end($settled['riwayat']);
    $undo=$ref2+['aksi'=>'batal','transaksi'=>$last['id'],'resi_id'=>$last['alokasi'][0]['id'],
        'nominal'=>$last['nominal'],'tanggal'=>$last['tanggal_bayar'],'sisa'=>0,'dibayar'=>150000];
    $undo['seluruh_resi']=true;
    $undo['transaksi_resi']=array_map('intval',array_column($last['alokasi'],'id'));
    try { salamPembayaran($koneksi,$undo,'Iza'); throw new RuntimeException('pembatalan massal diizinkan'); }
    catch (DomainException $e) { cekBayar(true,'tolak pembatalan seluruh resi dari halaman lama'); }
    unset($undo['seluruh_resi'],$undo['transaksi_resi'],$undo['resi_id']);
    $back=salamPembayaran($koneksi,$undo,'Iza');
    $julyRef=['id'=>2,'periode'=>'2026-07'];
    $prepaid=salamPembayaran($koneksi,$julyRef,'Iza');
    cekBayar($back['sisa']==150000 && $prepaid['dibayar']==50000 &&
        salamGetPemasukanBillingPeriode($koneksi,'2026-06','2026-06')==$before+50000,'batal Juni tidak membatalkan uang muka Juli');
    $txJuly=end($prepaid['riwayat']);
    salamPembayaran($koneksi,$julyRef+['aksi'=>'batal','transaksi'=>$txJuly['id'],'nominal'=>50000,
        'tanggal'=>$txJuly['tanggal_bayar'],'sisa'=>100000,'dibayar'=>50000],'Iza');
    cekBayar($back['sisa']==150000 && salamPembayaran($koneksi,$ref2,'Iza')['berikutnya']['nominal']==150000
        && salamGetPemasukanBillingPeriode($koneksi,'2026-06','2026-06')==$before,'batalkan uang muka sebelum pergantian bulan');
    $advance['token']=bin2hex(random_bytes(32));
    $settled=salamPembayaran($koneksi,$advance,'Iza');
    salamPastikanTagihanBulanBerjalan($koneksi,'2026-07-01');
    $july=salamPembayaran($koneksi,['id'=>2,'periode'=>'2026-07'],'Iza');
    cekBayar($july['sisa']==100000 && $july['dibayar']==50000,'saldo terbawa saat ganti bulan');
    cekBayar(salamGetPemasukanBillingPeriode($koneksi,'2026-06','2026-06')==$before+200000 &&
        salamGetPemasukanBillingPeriode($koneksi,'2026-07','2026-07')==0,'uang muka tidak dihitung dua kali');
    $koneksi->query("INSERT INTO pelanggan_samiran
        (id,nama,paket,alamat,waktu,langganan_selesai,tanggal_pasang,tagihan,tarif_langganan,status_bayar,status_pelanggan)
        VALUES (3,'Uji3','Dasar','Samiran','2026-12-01','2026-12-31','2025-12-01',60000,60000,'Belum Lunas','Aktif')");
    $koneksi->query("INSERT INTO tagihan_samiran
        (pelanggan_id,nama_snapshot,paket_snapshot,alamat_snapshot,periode,tanggal_jatuh_tempo,nominal_tagihan,status_bayar)
        VALUES (3,'Uji3','Dasar','Samiran','2025-12-01','2025-12-31',100000,'Belum Lunas'),
               (3,'Uji3','Dasar','Samiran','2026-11-01','2026-11-30',100000,'Belum Lunas')");
    $ref3=['id'=>3,'periode'=>'2026-12'];
    $plan=[];
    foreach (salamListTunggakanPelanggan($koneksi,3) as $bill) {
        $plan[]=['periode'=>$bill['periode'],'history_id'=>$bill['history_id'],'sisa'=>$bill['nominal'],
            'dibayar'=>0,'nominal'=>(int)$bill['nominal']];
    }
    $pay3=$ref3+['aksi'=>'bayar','gabung'=>true,'nominal'=>260000,'token'=>bin2hex(random_bytes(32)),'alokasi'=>$plan];
    $three=salamPembayaran($koneksi,$pay3,'Iza');
    $tx=end($three['riwayat']);
    $back=salamPembayaran($koneksi,$ref3+['aksi'=>'batal','transaksi'=>$tx['id'],'tanggal'=>$tx['tanggal_bayar'],
        'nominal'=>60000,'dibayar'=>60000,'sisa'=>0],'Iza');
    cekBayar(array_column($back['tunggakan'],'periode')===['2026-12'] && $back['sisa']==60000 &&
        array_sum(array_column(salamAlokasiResi($koneksi,3,$tx['alokasi'][0]['id']),'nominal'))==200000,
        'tiga bulan: Desember 2025 dan November 2026 tetap lunas');
    salamPembayaran($koneksi,$ref3+['aksi'=>'bayar','nominal'=>60000,'dibayar'=>0,'sisa'=>60000,'token'=>$back['token']],'Iza');
    salamPastikanTagihanBulanBerjalan($koneksi,'2027-01-01');
    $jan=salamPembayaran($koneksi,['id'=>3,'periode'=>'2027-01'],'Iza');
    cekBayar($jan['status']==='Belum Bayar' && $jan['sisa']==60000,'Januari bisa ditagih setelah Desember lunas');
} finally {
    $admin->query("DROP DATABASE $test");
}
