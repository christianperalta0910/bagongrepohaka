@foreach($subjects as $s)
@php
    $isAssigned  = $s->status === 'assigned';
    $assignments = $s->assignments ?? collect();
    $profCount   = $assignments->count();
@endphp
<div class="p-4 rounded-xl border cursor-pointer transition-all hover:shadow-md hover:border-blue-200 hover:bg-blue-50/30
     {{ $isAssigned ? 'border-gray-100 bg-gray-50' : 'border-yellow-100 bg-yellow-50/30' }}"
     onclick="openSubjectDetail({{ $s->id }})">

    <div class="flex items-start justify-between gap-3">
        <div class="flex items-start gap-3 min-w-0">
            <div class="w-8 h-8 rounded-lg {{ $isAssigned ? 'bg-blue-100' : 'bg-yellow-100' }} flex items-center justify-center flex-shrink-0 mt-0.5">
                <i data-lucide="book-open" class="w-4 h-4 {{ $isAssigned ? 'text-blue-600' : 'text-yellow-600' }}"></i>
            </div>
            <div class="min-w-0">
                <div class="font-semibold text-gray-900 text-sm">{{ $s->name }}</div>
                <div class="text-xs text-gray-400 font-mono mt-0.5">{{ $s->code }}
                    <span class="font-sans text-gray-300 mx-1">·</span>
                    <span class="font-sans">{{ $s->units }} unit{{ $s->units !== 1 ? 's' : '' }}</span>
                    @if($s->department ?? false)
                    <span class="font-sans text-gray-300 mx-1">·</span>
                    <span class="font-sans">{{ $s->department }}</span>
                    @endif
                </div>
            </div>
        </div>
        <div class="flex items-center gap-2 flex-shrink-0">
            @if($isAssigned)
                <span class="text-xs font-bold bg-green-100 text-green-700 px-2.5 py-1 rounded-full">ASSIGNED</span>
            @else
                <span class="text-xs font-bold bg-yellow-100 text-yellow-700 px-2.5 py-1 rounded-full">UNASSIGNED</span>
            @endif
            <i data-lucide="chevron-right" class="w-4 h-4 text-gray-300"></i>
        </div>
    </div>

    {{-- Assigned professors with slot tooltips --}}
    @if($profCount > 0)
    <div class="mt-3 pt-3 border-t border-gray-100 space-y-3">
        @foreach($assignments as $a)
        @if($a->teacher)
        @php
            $t = $a->teacher;
            $teacherSlots = \App\Models\Assignment::with('subject')
                ->where('teacher_id', $t->id)
                ->whereIn('status', ['approved','flagged','pending'])
                ->get()
                ->mapWithKeys(fn($x) => [
                    strtolower($x->assigned_day ?? '').'_'.($x->assigned_time ?? '') => $x->subject->name ?? 'Unknown'
                ]);
            $avail = $t->availability ?? [];
            $grouped = [];
            foreach ($avail as $slot) {
                $slot = trim($slot);
                if (str_contains($slot, ':')) {
                    $cp = strpos($slot, ':');
                    $d  = strtolower(trim(substr($slot, 0, $cp)));
                    $tm = trim(substr($slot, $cp + 1));
                    $grouped[$d][] = $tm;
                }
            }
            $dayColors = ['mon'=>'bg-blue-500','tue'=>'bg-violet-500','wed'=>'bg-emerald-500','thu'=>'bg-fuchsia-500','fri'=>'bg-rose-500','sat'=>'bg-orange-500','sun'=>'bg-red-600'];
        @endphp
        <div onclick="event.stopPropagation()">
            <div class="flex items-center gap-2 mb-2">
                <div class="w-6 h-6 rounded-full bg-primary-100 flex items-center justify-center flex-shrink-0">
                    <span class="text-[9px] font-bold text-primary-600">
                        {{ collect(explode(' ', $t->name))->map(fn($w)=>strtoupper(substr($w,0,1)))->take(2)->join('') }}
                    </span>
                </div>
                <span class="text-xs font-semibold text-gray-800">{{ $t->name }}</span>
                <span class="text-xs text-gray-400">{{ $t->employee_id }}</span>
                @if($a->is_overload)
                <span class="text-[10px] bg-red-100 text-red-600 px-1.5 py-0.5 rounded font-bold">OVERLOAD</span>
                @endif
            </div>

            @if(!empty($grouped))
            <div class="space-y-1.5 ml-8">
                @foreach($grouped as $day => $times)
                @php $dc = $dayColors[$day] ?? 'bg-gray-400'; @endphp
                <div class="flex items-start gap-1.5 flex-wrap">
                    <span class="{{ $dc }} text-white text-xs font-bold px-1.5 py-0.5 rounded w-9 text-center flex-shrink-0 leading-4">{{ ucfirst($day) }}</span>
                    @foreach($times as $time)
                    @php
                        $slotKey       = $day.'_'.$time;
                        $occupiedBy    = $teacherSlots[$slotKey] ?? null;
                        $isThisSubject = $occupiedBy === $s->name;

                        if ($isThisSubject) {
                            $slotClass   = 'background:#dbeafe;border-color:#93c5fd;color:#1e40af;font-weight:600;';
                            $tooltipBg   = '#2563eb';
                            $tooltipText = '✅ ' . $s->name;
                        } elseif ($occupiedBy) {
                            $slotClass   = 'background:#fff7ed;border-color:#fdba74;color:#c2410c;';
                            $tooltipBg   = '#ea580c';
                            $tooltipText = '🔒 Occupied: ' . $occupiedBy;
                        } else {
                            $slotClass   = 'background:#fff;border-color:#e5e7eb;color:#6b7280;';
                            $tooltipBg   = '#1f2937';
                            $tooltipText = '🟢 Free slot';
                        }
                    @endphp
                    <span class="slot-tag text-xs px-2 py-0.5 rounded-md leading-4 border cursor-default inline-flex items-center gap-1"
                          style="{{ $slotClass }}"
                          data-tooltip="{{ $tooltipText }}"
                          data-tooltip-bg="{{ $tooltipBg }}">
                        {{ $time }}
                    </span>
                    @endforeach
                </div>
                @endforeach
            </div>
            @endif
        </div>
        @endif
        @endforeach
    </div>
    @else
    <div class="mt-3 pt-3 border-t border-gray-100 flex items-center gap-1.5 text-xs text-gray-400 italic">
        <i data-lucide="user-x" class="w-3.5 h-3.5"></i>
        No professor assigned yet — click to view details
    </div>
    @endif
</div>
@endforeach

{{-- Shared tooltip element --}}
<div id="slot-tooltip" style="
    position:fixed;
    display:none;
    z-index:9999;
    padding:6px 10px;
    border-radius:8px;
    font-size:12px;
    font-weight:500;
    color:white;
    pointer-events:none;
    white-space:nowrap;
    box-shadow:0 4px 12px rgba(0,0,0,0.15);
    transition: opacity 0.1s;
"></div>

<script>
(function() {
    const tooltip = document.getElementById('slot-tooltip');

    document.addEventListener('mouseover', function(e) {
        const el = e.target.closest('.slot-tag');
        if (!el) return;
        const text = el.dataset.tooltip;
        const bg   = el.dataset.tooltipBg || '#1f2937';
        if (!text) return;
        tooltip.textContent = text;
        tooltip.style.background = bg;
        tooltip.style.display = 'block';
    });

    document.addEventListener('mousemove', function(e) {
        if (tooltip.style.display === 'none') return;
        tooltip.style.left = (e.clientX + 12) + 'px';
        tooltip.style.top  = (e.clientY - 32) + 'px';
    });

    document.addEventListener('mouseout', function(e) {
        if (e.target.closest('.slot-tag')) {
            tooltip.style.display = 'none';
        }
    });
})();
</script>