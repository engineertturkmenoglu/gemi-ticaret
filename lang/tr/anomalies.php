<?php

declare(strict_types=1);

return [
    'title' => 'İstisnalar',
    'open' => 'İstisnalar',
    'subtitle' => 'Seferler, rakamlar, fotoğraflar, sözleşmeler ve mutabakat üzerinde kurala dayalı kontroller. Koşul ortadan kalkınca otomatik çözülür.',
    'detect' => 'Şimdi kontrol et',
    'active' => 'Açık ve görülen',
    'all' => 'Tümü',
    'none' => 'Bu filtrelere uyan istisna yok.',
    'detected' => 'ilk tespit :first, son :last',
    'open_trip' => 'sefer',
    'changed_by' => ':name, :time',
    'fields' => [
        'status' => 'Durum',
        'severity' => 'Önem',
        'rule' => 'Kontrol',
        'reason' => 'Bu neden sorun değil?',
    ],
    'severities' => [
        'low' => 'Düşük',
        'medium' => 'Orta',
        'high' => 'Yüksek',
        'critical' => 'Kritik',
    ],
    'statuses' => [
        'open' => 'Açık',
        'acknowledged' => 'Görüldü',
        'dismissed' => 'Yok sayıldı',
        'resolved' => 'Çözüldü',
    ],
    'actions' => [
        'open' => 'Yeniden aç',
        'acknowledged' => 'Görüldü olarak işaretle',
        'dismissed' => 'Yok say',
    ],
    'rules' => [
        'claim_time_bar_approaching' => [
            'title' => 'Talep zaman aşımı yaklaşıyor',
            'detail' => ':reference (:title) talebi :time_bar tarihine kadar iletilmeli — :days_count gün kaldı.',
        ],
        'claim_time_bar_missed' => [
            'title' => 'Talep zaman aşımı kaçırıldı',
            'detail' => ':reference (:title) talebi :time_bar tarihine kadar iletilmedi (:days_count gün önce).',
        ],
        'claim_time_bar_unknown' => [
            'title' => 'Zaman aşımı tarihi olmayan demuraj talebi',
            'detail' => ':reference (:title) talebinin zaman aşımı tarihi yok: sözleşmeden belirleyin.',
        ],
        'sanctions_hit' => [
            'title' => 'Bu operasyondaki bir taraf yaptırım listesiyle eşleşti',
            'detail' => ':name, :list listesinde :matches kayıtla eşleşti (liste sürümü :version). Hiçbir şey engellenmedi: eşleşmeyi inceleyip gerekçeyle temize alın ya da işi durdurun.',
        ],
        'invoice_overbilling' => [
            'title' => 'Kayıtların desteklediğinden fazla fatura',
            'detail' => ':counterparty firmasının :invoice faturası :category için :billed istiyor; beklenen :expected (%:variance_pct).',
        ],
        'claim_after_time_bar' => [
            'title' => 'Zaman aşımından sonra gelen talep',
            'detail' => ':reference (:title) talebi :time_bar zaman aşımından sonra alındı ve reddedilebilir.',
        ],
        'leg_shortage' => [
            'title' => 'Seferde tolerans dışı eksik',
            'detail' => ':vehicle (sefer #:sequence) liman tartımına göre :variance_kg kg (%:variance_pct) eksik teslim etti; izin verilen :allowed_kg kg.',
        ],
        'leg_gain' => [
            'title' => 'Seferde tolerans dışı fazla',
            'detail' => ':vehicle (sefer #:sequence) limanda tartılandan :variance_kg kg (%:variance_pct) ağır vardı; izin verilen :allowed_kg kg.',
        ],
        'overdue_in_transit' => [
            'title' => 'Araç yolda gecikti',
            'detail' => ':vehicle (sefer #:sequence) :elapsed_hours saat önce çıktı; bu operasyonun seferleri normalde :threshold_hours saatte varıyor.',
        ],
        'unregistered_vehicle' => [
            'title' => 'Araç filo kaydında yok',
            'detail' => ':vehicle (sefer #:sequence) bir nakliyeciye kayıtlı değil.',
        ],
        'photo_evidence_review' => [
            'title' => 'Fiş fotoğrafı incelenmeli',
            'detail' => ':vehicle (sefer #:sequence): :flags.',
        ],
        'duplicate_ticket' => [
            'title' => 'Fiş numarası iki kez kullanıldı',
            'detail' => ':vehicle (sefer #:sequence) üzerindeki :ticket numaralı fiş daha önce :first_vehicle (sefer #:first_sequence) tarafından kullanıldı.',
        ],
        'over_capacity' => [
            'title' => 'Araç kapasitesinin üzerinde yük',
            'detail' => ':vehicle (sefer #:sequence) :net_kg kg taşıdı; kayıtlı kapasite :capacity_kg kg.',
        ],
        'deadfreight' => [
            'title' => 'Sözleşme minimumunun altında yükleme (deadfreight)',
            'detail' => ':contract sözleşmesi: yüklenen :loaded_qty, minimum :minimum_qty (sözleşme :contracted_qty, %:shortfall_pct eksik).',
        ],
        'reconciliation_outside_tolerance' => [
            'title' => 'Mutabakat tolerans dışında',
            'detail' => ':comparison (:stage): %:variance_pct.',
        ],
    ],
    'errors' => [
        'reason_required' => 'Lütfen bir gerekçe yazın (en az 5 karakter).',
        'transition' => 'Bu durum değişikliği mümkün değil.',
    ],
    'flash' => [
        'detected' => 'Kontrol edildi: :active açık, :created yeni, :reopened yeniden açıldı, :resolved çözüldü.',
        'triaged' => 'Durum güncellendi.',
    ],
];
