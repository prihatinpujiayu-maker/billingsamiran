# Log WhatsApp per Wilayah

Aplikasi tidak membatasi jumlah pelanggan atau berapa kali tagihan dan resi dapat dikirim ulang. Dashboard membuka WhatsApp langsung. Endpoint lama `method=check` mengembalikan `limit: null` dan `reached_limit: false`. Nilai `count` hanya menghitung entri log hari ini.

Log pengiriman tetap memakai tabel `message_send_log`. Nilai kolom `wilayah` sekarang mengikuti alamat pelanggan atau wilayah Admin yang sedang login, sehingga hitungan pengiriman setiap wilayah tidak tercampur.
