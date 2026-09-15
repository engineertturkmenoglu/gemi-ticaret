<?php

declare(strict_types=1);

return [
    'title' => 'Roller ve yetkiler',
    'subtitle' => 'Roller yetkileri bir araya getirir. Erişim her zaman aktif şirketteki yetkilere göre kontrol edilir.',
    'system_roles' => 'Hazır roller',
    'system_roles_help' => 'CargoFlow tarafından yönetilir ve tüm şirketlerde aynıdır. Farklı bir şeye ihtiyacınız varsa özel rol oluşturun.',
    'custom_roles' => 'Özel roller',
    'custom_roles_help' => 'Şirketinizin tanımladığı roller.',
    'no_custom_roles' => 'Şirketiniz henüz özel rol oluşturmadı.',
    'create' => 'Yeni özel rol',
    'edit' => 'Rolü düzenle',
    'delete' => 'Rolü sil',
    'delete_confirm' => 'Bu rol silinsin mi? Bu işlem geri alınamaz.',
    'built_in' => 'Hazır',
    'custom' => 'Özel',
    'permissions_count' => ':count yetki|:count yetki',
    'members_count' => ':count üye|:count üye',
    'fields' => [
        'name' => 'Rol adı',
        'description' => 'Açıklama',
        'permissions' => 'Yetkiler',
    ],
    'permissions_help' => 'Yalnızca kendinizde olan yetkileri verebilirsiniz. Sahip olmadığınız yetkiler kilitli gösterilir.',
    'not_grantable' => 'Bu yetkiye sahip değilsiniz',
    'select_all' => 'Tümünü seç',
    'read_only_notice' => 'Hazır roller değiştirilemez.',
    'flash' => [
        'created' => 'Rol oluşturuldu.',
        'updated' => 'Rol güncellendi.',
        'deleted' => 'Rol silindi.',
    ],
    'errors' => [
        'in_use' => 'Bu rol :count üyeye atanmış. Silmeden önce üyelere başka rol atayın.|Bu rol :count üyeye atanmış. Silmeden önce üyelere başka rol atayın.',
    ],
    'validation' => [
        'reserved_name' => 'Bu ad hazır bir rol için ayrılmıştır.',
        'escalation' => 'Sahip olmadığınız yetkileri veremezsiniz.',
    ],
];
