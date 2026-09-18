<?php

declare(strict_types=1);

return [
    'title' => 'Kontrol paneli',
    'greeting' => 'Merhaba, :name',
    'period_range' => ':from – :to',
    'periods' => [
        'month' => 'Bu ay',
        'quarter' => 'Bu çeyrek',
        'year' => 'Bu yıl',
        '12m' => 'Son 12 ay',
    ],
    'pulse' => [
        'completed' => 'Tamamlanan operasyon',
        'active' => 'Şu an yürüyen',
        'upcoming' => ':count tanesi sırada',
        'delivered' => 'Sahaya teslim',
        'trips' => 'Kamyon seferi',
        'vs_previous' => 'önceki döneme göre',
        'no_comparison' => 'karşılaştıracak dönem yok',
    ],
    'chart' => [
        'title' => 'Son on iki ay',
        'help' => 'Her ay sahaya teslim edilen yük; üstündeki rakam o ay tamamlanan operasyon sayısı.',
        'completed' => ':count tamamlandı',
        'legend' => 'Sütunlar: teslim edilen yük · Üstteki rakam: o ay tamamlanan operasyon.',
        'empty' => 'Henüz teslim edilen yük yok, çizilecek geçmiş de yok.',
    ],
    'watch' => [
        'title' => 'Şu an açık olanlar',
        'exceptions' => 'Açık istisnalar',
        'claims' => 'Açık talepler',
        'time_bars' => '14 gün içinde dolan zaman aşımı',
        'invoices' => 'Karar bekleyen fatura',
        'claimed' => 'Talep edilen, tahsil edilmeyen',
        'invoiced' => 'Gelen, onaylanmayan',
        'result' => 'Dönem sonucu',
    ],
    'attention' => [
        'title' => 'Dikkat gerektirenler',
        'none' => 'Şu anda dikkat gerektiren bir şey yok.',
        'no_operations' => 'Henüz takip edilen operasyon yok, bu yüzden operasyonel istisna da yok.',
        'two_factor' => 'Hesabınızda iki adımlı doğrulama etkin değil.',
        'two_factor_action' => 'Şimdi etkinleştir',
    ],
    'company' => [
        'title' => 'Şirket çalışma alanı',
        'locale' => 'Varsayılan dil',
        'timezone' => 'Varsayılan saat dilimi',
        'currency' => 'Raporlama para birimi',
        'units' => 'Görüntüleme birimleri',
    ],
];
