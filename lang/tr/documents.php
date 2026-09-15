<?php

declare(strict_types=1);

return [
    'title' => 'Belgeler',
    'empty' => 'Henüz belge eklenmedi.',
    'upload' => 'Belge yükle',
    'upload_help' => '25 MB\'a kadar PDF, görsel, Word, Excel, CSV veya metin. Dosyalar gizli saklanır ve parmak izi (SHA-256) alınır.',
    'download' => 'İndir',
    'delete' => 'Kaldır',
    'delete_confirm' => 'Bu belge listeden kaldırılsın mı? Orijinal dosya denetim kaydı için saklanır.',
    'uploaded_by' => ':name, :time',
    'fingerprint' => 'SHA-256 :hash',
    'fields' => [
        'file' => 'Dosya',
        'document_type' => 'Belge türü',
        'title' => 'Başlık',
    ],
    'types' => [
        'bill_of_lading' => 'Konşimento',
        'sales_contract' => 'Satış sözleşmesi',
        'purchase_contract' => 'Alım sözleşmesi',
        'charter_party' => 'Çarter parti',
        'notice_of_readiness' => 'Hazırlık bildirimi (NOR)',
        'statement_of_facts' => 'Olay tutanağı (SOF)',
        'draft_survey_report' => 'Draft survey raporu',
        'weighbridge_ticket' => 'Kantar fişi',
        'certificate_of_quality' => 'Kalite sertifikası',
        'invoice' => 'Fatura',
        'correspondence' => 'Yazışma',
        'import_file' => 'İçe aktarma dosyası',
        'other' => 'Diğer',
    ],
    'errors' => [
        'type_not_allowed' => 'Bu dosya türü kabul edilmiyor.',
        'size' => 'Dosya boş veya 25 MB\'tan büyük.',
        'duplicate' => 'Aynı dosya burada zaten ekli.',
        'storage' => 'Dosya kaydedilemedi. Lütfen tekrar deneyin.',
        'in_use_as_evidence' => 'Bu belge kayıtlı verilerin kanıtıdır ve kaldırılamaz.',
        'integrity' => 'Bu belge bütünlük kontrolünden geçemedi ve sunulamıyor. Olay kaydedildi.',
    ],
    'flash' => [
        'uploaded' => 'Belge yüklendi.',
        'deleted' => 'Belge kaldırıldı.',
    ],
];
