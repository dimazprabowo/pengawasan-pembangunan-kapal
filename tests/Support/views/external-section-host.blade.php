<div>
    <x-laporan-mingguan.external-reports-section
        :laporan-external="$laporanExternal"
        :deleting-external-id="$deletingExternalId"
        :rows-model="$day === null ? 'laporanExternal' : 'laporanExternal.'.$day"
        :day="$day" />
</div>
