<?php

declare(strict_types=1);

return [
    'title' => 'Roles & permissions',
    'subtitle' => 'Roles bundle permissions. Access is always checked against permissions in the current company.',
    'system_roles' => 'Built-in roles',
    'system_roles_help' => 'Maintained by CargoFlow and identical for every company. Copy their intent into a custom role if you need something different.',
    'custom_roles' => 'Custom roles',
    'custom_roles_help' => 'Roles defined by your company.',
    'no_custom_roles' => 'Your company has not created custom roles yet.',
    'create' => 'New custom role',
    'edit' => 'Edit role',
    'delete' => 'Delete role',
    'delete_confirm' => 'Delete this role? This cannot be undone.',
    'built_in' => 'Built-in',
    'custom' => 'Custom',
    'permissions_count' => ':count permission|:count permissions',
    'members_count' => ':count member|:count members',
    'fields' => [
        'name' => 'Role name',
        'description' => 'Description',
        'permissions' => 'Permissions',
    ],
    'permissions_help' => 'You can only grant permissions you hold yourself. Permissions you do not hold are shown locked.',
    'not_grantable' => 'You do not hold this permission',
    'select_all' => 'Select all',
    'read_only_notice' => 'Built-in roles cannot be changed.',
    'flash' => [
        'created' => 'Role created.',
        'updated' => 'Role updated.',
        'deleted' => 'Role deleted.',
    ],
    'errors' => [
        'in_use' => 'This role is assigned to :count member. Reassign them before deleting.|This role is assigned to :count members. Reassign them before deleting.',
    ],
    'validation' => [
        'reserved_name' => 'This name is reserved for a built-in role.',
        'escalation' => 'You cannot grant permissions you do not hold.',
    ],
];
