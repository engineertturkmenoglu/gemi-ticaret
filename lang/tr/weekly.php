<?php

declare(strict_types=1);

// Şirket sahibine pazartesi sabahı giden özet.
return [
    'subject' => ':company · :from – :to haftası',
    'greeting' => 'Günaydın :name',
    'intro' => ':company şirketinin :from – :to haftası, bu sabah yürüyen işler ve bu hafta ilgi bekleyenler.',
    'sections' => [
        'week' => 'Geçen hafta',
        'under_way' => 'Şu an yürüyenler',
        'attention' => 'İlgi bekleyenler',
    ],
    'figure' => 'Gösterge',
    'this_week' => 'Geçen hafta',
    'week_before' => 'Önceki hafta',
    'change' => 'Değişim',
    'completed' => 'Tamamlanan operasyon',
    'delivered' => 'Sahaya teslim edilen yük',
    'trips' => 'Kamyon seferi',
    'finished_intro' => 'Geçen hafta tamamlananlar (:count):',
    'result_line' => 'sonuç :result (:margin)',
    'result' => 'Geçen hafta biten operasyonların sonucu',
    'demurrage' => 'Aleyhimize işleyen sürastarya',
    'on_demurrage' => '{1} :count operasyon sürastaryada|[2,*] :count operasyon sürastaryada',
    'none_under_way' => 'Şu anda limanda ya da tahliyede gemi yok.',
    'progress' => '%:pct tahliye edildi',
    'completion' => 'tahmini bitiş :time',
    'behind' => 'sözleşmenin gerektirdiği hızın altında',
    'exceptions' => '{0} Açık istisna yok.|{1} :count açık istisna|[2,*] :count açık istisna',
    'time_bar' => 'zaman aşımı :date, :days gün kaldı',
    'time_bar_missed' => 'zaman aşımı :days gün önce doldu',
    'invoices' => '{1} :count gelen fatura karar bekliyor.|[2,*] :count gelen fatura karar bekliyor.',
    'open' => 'Kontrol paneline git',
    'why' => 'Bu e-postayı :company yönetim görünümüne sahip olduğunuz için her pazartesi alıyorsunuz. Her rakam ekranlarla aynı kayıtlardan okunur.',
];
