<span @class([
    'inline-flex rounded-full px-2 py-0.5 text-xs font-medium',
    'bg-slate-100 text-slate-700' => in_array($status->value, ['draft', 'planned'], true),
    'bg-sky-50 text-sky-800' => in_array($status->value, ['nominated', 'arrived', 'berthed'], true),
    'bg-brand-50 text-brand-700' => $status->value === 'discharging',
    'bg-emerald-50 text-emerald-700' => in_array($status->value, ['completed', 'reconciled', 'closed'], true),
    'bg-red-50 text-red-700' => $status->value === 'cancelled',
])>{{ $status->label() }}</span>
