document.querySelectorAll('[data-instalasi-form]').forEach(section => {
    const nominal = section.querySelector('[name="instalasi[nominal]"]');
    const status = section.querySelector('[name="instalasi[status_bayar]"]');
    const tanggal = section.querySelector('[name="instalasi[tanggal_bayar]"]');
    const keterangan = section.querySelector('[name="instalasi[keterangan]"]');
    const indikator = section.querySelector('[name="instalasi_diubah"]');
    const fields = [nominal, status, tanggal, keterangan];
    const nilai = () => fields.map(field => field.value).join('\u0000');
    const nilaiAwal = nilai();
    const pernahDiubah = indikator?.value === '1';

    function tampilkanIsian() {
        const adaNominal = nominal.value !== '';
        section.querySelectorAll('[data-instalasi-tambahan]').forEach(item => {
            item.hidden = !adaNominal;
        });
        const tampilkanTanggal = adaNominal && status.value === 'Lunas';
        tanggal.closest('[data-instalasi-tanggal]').hidden = !tampilkanTanggal;
        tanggal.disabled = !tampilkanTanggal;
        if (indikator) indikator.value = pernahDiubah || nilai() !== nilaiAwal ? '1' : '0';
    }

    section.addEventListener('input', tampilkanIsian);
    section.addEventListener('change', tampilkanIsian);
    section.closest('form').addEventListener('reset', () => setTimeout(tampilkanIsian, 0));
    tampilkanIsian();
});

if (new URLSearchParams(location.search).get('instalasi') === '1') {
    document.getElementById('edit-biaya-instalasi')?.scrollIntoView({ block: 'start' });
}
