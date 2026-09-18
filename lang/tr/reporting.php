<?php

declare(strict_types=1);

return [
    'executive' => [
        'title' => 'Yönetim görünümü',
        'subtitle' => 'Bütün portföy :currency cinsinden: ne hareket ediyor, ne risk altında ve tamamlanan operasyonlar ne getirdi. Her rakam, sahibi olan ekrandan geliyor.',
        'ask' => 'Okuma iste',
        'reading_title' => 'Okuma',
        'active' => 'Yürüyen operasyon',
        'exceptions' => 'Açık istisna',
        'demurrage' => 'Aleyhimize demuraj',
        'on_demurrage' => ':count operasyon demurajda',
        'result' => 'Sonuç, son 90 gün',
        'completed' => ':count tamamlanan operasyondan',
        'time_bars' => 'Talep zaman aşımları',
        'no_time_bars' => 'Açık taleplerin hiçbirinde zaman aşımı tarihi yok.',
        'days_left' => ':days gün',
        'invoices' => 'Karar bekleyen faturalar',
        'invoices_help' => ':amount tutarında fatura alındı, henüz onaylanmadı ya da reddedilmedi.',
        'no_invoices' => 'Bekleyen gelen fatura yok.',
        'overbilled' => 'kayıtlarımızın üstünde',
        'facts_title' => 'Bunun arkasındaki rakamlar',
        'facts_help' => 'Deterministik olarak hesaplandı. Renkli işaretli kimlikler okumanın atıf yaptığı olgular.',
    ],
    'gaps' => [
        'no_bl_quantity' => 'Yürüyen operasyonlar için konşimento miktarı kayıtlı değil, bu yüzden taşınan yük toplanamıyor.',
        'voyage_limit' => 'Burada yalnızca son :count seferi sayılıyor.',
        'result_limit' => 'Sonuçta yalnızca en son 50 tamamlanmış operasyon sayılıyor.',
        'unconverted' => ':count tutarın kayıtlı kuru yok ve toplamlara girmiyor.',
    ],
];
