<?php

declare(strict_types=1);

return [
    'photo' => 'Fiş fotoğrafı',
    'attach' => 'Fiş fotoğrafı ekle',
    'attach_help' => 'Fotoğraf, tartımın kaydedildiği yer ve zamanla karşılaştırılır.',
    'document_title' => 'Fiş fotoğrafı · :vehicle #:sequence',
    'captured' => 'Çekim :time',
    'distance' => ':reference :distance m uzakta',
    'port_distance' => 'Limana :distance m uzakta',
    'time_delta' => 'Kaydedilen tartım saatinden :minutes dk fark',
    'camera' => 'Kamera: :camera',
    'software' => 'Yazılım: :software',
    'view_photo' => 'Fotoğrafı gör',
    'references' => [
        'device' => 'Kayıt cihazının konumuna',
        'port' => 'Limana',
    ],
    'statuses' => [
        'consistent' => 'Fotoğraf tutarlı',
        'partial' => 'Fotoğraf kısmen doğrulandı',
        'review' => 'Fotoğraf incelenmeli',
    ],
    'flags' => [
        'far_from_site' => 'Tartım yerinden uzakta çekilmiş',
        'destination_at_port' => 'Varış fişi limanda çekilmiş',
        'time_mismatch' => 'Kaydedilen tartım saatinden farklı bir zamanda çekilmiş',
        'captured_in_future' => 'Çekim zamanı yükleme zamanından sonra',
        'editing_software' => 'Görüntü düzenleme yazılımıyla kaydedilmiş',
        'modified_after_capture' => 'Görüntü çekildikten sonra değiştirilmiş',
        'photo_reused' => 'Aynı fotoğraf başka bir tartıma da eklenmiş',
        'no_metadata' => 'Görüntüde kamera verisi (EXIF) yok',
        'no_capture_time' => 'Görüntüde çekim zamanı yok',
        'no_location' => 'Görüntüde GPS konumu yok',
        'no_reference_location' => 'Karşılaştırılacak bilinen bir konum yok',
        'timezone_assumed' => 'Kamera saat dilimi yok; liman saati varsayıldı',
    ],
    'errors' => [
        'not_a_ticket' => 'Fotoğraf yalnızca bir seferin kantar ölçümüne eklenebilir.',
        'not_an_image' => 'Lütfen bir fotoğraf yükleyin (JPEG, PNG, WebP veya HEIC).',
        'already_attached' => 'Bu fotoğraf bu ölçüme zaten eklenmiş.',
    ],
    'flash' => [
        'attached' => 'Fotoğraf eklendi: :status.',
    ],
];
