<?php

declare(strict_types=1);

return [
    'hub' => [
        'title' => 'Ayarlar',
        'subtitle' => 'İşletilmeyen, yapılandırılan her şey — hesabınız, şirket, referans verileri, kullanılabilecek bağlantılar ve neyin değiştiğinin kaydı.',
        'empty' => 'Burada yapılandırabileceğiniz bir şey yok.',
    ],
    'groups' => [
        'company' => 'Siz ve şirket',
        'reference' => 'Referans verileri',
        'integrations' => 'Bağlantılar',
        'trust' => 'Güven',
    ],
    'sections' => [
        'profile' => ['label' => 'Profil ve güvenlik', 'help' => 'Adınız, diliniz, saat diliminiz, parola ve iki adımlı doğrulama.'],
        'company' => ['label' => 'Şirket ayarları', 'help' => 'Raporlama para birimi, varsayılan dil, saat dilimi ve görüntüleme birimleri.'],
        'members' => ['label' => 'Üyeler', 'help' => 'Kimin erişimi var, ne yapabilir ve bekleyen davetler.'],
        'roles' => ['label' => 'Roller ve yetkiler', 'help' => 'Her rolün ne görüp ne yapabileceği; yetki rol adına değil hakka bağlıdır.'],
        'exchange_rates' => ['label' => 'Döviz kurları', 'help' => 'Her çevrimin kullandığı kayıtlı kurlar ve günlük merkez bankası beslemesi.'],
        'sof_event_types' => ['label' => 'Olgu tutanağı olayları', 'help' => 'Bir liman operasyonunda kaydedilebilecek olaylar ve hangilerinin staryaya girdiği.'],
        'inbound_mail' => ['label' => 'E-posta ile belge', 'help' => 'Ekleri operasyona dosyalayan adres ve gelenler.'],
        'erp_exports' => ['label' => 'Muhasebe aktarımı', 'help' => 'Kapanmış fatura ve maliyetler imzalı paket olarak, her kayıt tam bir kez.'],
        'ai' => ['label' => 'Yapay zekâ', 'help' => 'Açık mı, ne için kullanıldı ve maliyeti ne oldu.'],
        'audit' => ['label' => 'Denetim kaydı', 'help' => 'Her durum değişikliği, hash zinciriyle; değiştirilmediğini ispatlayan komutla birlikte.'],
    ],
];
