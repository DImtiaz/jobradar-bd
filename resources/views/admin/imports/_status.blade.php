<span @class([
    'text-xs rounded-full px-2 py-0.5',
    'bg-green-50 text-green-700' => $status === 'parsed',
    'bg-red-50 text-red-700' => $status === 'failed',
    'bg-amber-50 text-amber-700' => $status === 'processing',
    'bg-gray-100 text-gray-600' => $status === 'pending',
])>{{ $status }}</span>
