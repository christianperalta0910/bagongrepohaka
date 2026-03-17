@extends('layouts.app')

@section('title', 'AI Assignment')
@section('page-title', 'AI Load Assignment')
@section('page-subtitle', 'Auto-match teachers to subjects based on expertise and available schedule slots')

@section('content')
<div class="p-8 space-y-8">

    {{-- Stats --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-5">
        @php
            $cards = [
                ['label' => 'Total Assignments',  'value' => $stats['total'],    'icon' => 'layers',         'color' => 'text-gray-600',   'bg' => 'bg-gray-100'],
                ['label' => 'Auto-Assigned',       'value' => $stats['approved'], 'icon' => 'check-circle',   'color' => 'text-green-600',  'bg' => 'bg-green-100'],
                ['label' => 'Flagged / Overload',  'value' => $stats['flagged'],  'icon' => 'alert-triangle', 'color' => 'text-red-600',    'bg' => 'bg-red-100'],
                ['label' => 'Unassigned Subjects', 'value' => $subjects->count(), 'icon' => 'book-open',      'color' => 'text-yellow-600', 'bg' => 'bg-yellow-100'],
            ];
        @endphp
        @foreach($cards as $card)
        <div class="bg-white rounded-2xl border border-gray-100 p-5 shadow-sm">
            <div class="{{ $card['bg'] }} p-2.5 rounded-xl w-fit mb-3">
                <i data-lucide="{{ $card['icon'] }}" class="w-5 h-5 {{ $card['color'] }}"></i>
            </div>
            <div class="text-2xl font-bold text-gray-900">{{ $card['value'] }}</div>
            <div class="text-xs text-gray-500 mt-0.5">{{ $card['label'] }}</div>
        </div>
        @endforeach
    </div>

    {{-- Faculty Teaching Load Summary — only shown before SmartLoad runs --}}
    @if($teachers->count() > 0 && $stats['total'] === 0)
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
        <div class="flex items-center gap-2 mb-5">
            <i data-lucide="bar-chart-2" class="w-5 h-5 text-primary-500"></i>
            <h3 class="font-semibold text-gray-900">Faculty Teaching Load Summary</h3>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
            @foreach($teachers as $t)
            @php
                $total        = $t->total_assigned_units;
                $max          = $t->max_units;
                $pct          = $t->load_percentage;
                $barColor     = $pct >= 90 ? 'bg-red-500' : ($pct >= 75 ? 'bg-yellow-500' : 'bg-green-500');
                $textColor    = $pct >= 90 ? 'text-red-600' : ($pct >= 75 ? 'text-yellow-600' : 'text-green-600');
                $subjectCount = $t->activeAssignments()->count();
                $avail        = $t->availability ?? [];
                $panelDayColors = ['mon'=>'bg-blue-500','tue'=>'bg-violet-500','wed'=>'bg-emerald-500','thu'=>'bg-fuchsia-500','fri'=>'bg-rose-500','sat'=>'bg-orange-500','sun'=>'bg-red-600'];
                $tGrouped = [];
                foreach ($avail as $slot) {
                    $slot = trim($slot);
                    if (str_contains($slot, ':')) {
                        $cp = strpos($slot, ':');
                        $d  = strtolower(trim(substr($slot, 0, $cp)));
                        $tm = trim(substr($slot, $cp + 1));
                        $tGrouped[$d][] = $tm;
                    }
                }
                $empBadge = match($t->employment_type ?? 'full_time') {
                    'full_time'      => ['bg' => 'bg-blue-100 text-blue-700',   'label' => '● Full Time'],
                    'part_time_load' => ['bg' => 'bg-violet-100 text-violet-700','label' => '◑ Part Time Load'],
                    'part_time'      => ['bg' => 'bg-gray-100 text-gray-600',   'label' => '○ Part Time'],
                    default          => ['bg' => 'bg-gray-100 text-gray-600',   'label' => '○ Part Time'],
                };
            @endphp
            <div class="p-4 rounded-xl bg-gray-50 border border-gray-100">
                <div class="flex items-start justify-between gap-2 mb-2">
                    <div class="min-w-0">
                        <div class="text-sm font-semibold text-gray-800 truncate">{{ $t->name }}</div>
                        <div class="flex items-center gap-1.5 mt-0.5 flex-wrap">
                            <span class="text-xs text-gray-400">{{ $subjectCount }} subject{{ $subjectCount !== 1 ? 's' : '' }} · {{ $t->department }}</span>
                            <span class="text-xs font-semibold px-1.5 py-0.5 rounded {{ $empBadge['bg'] }}">{{ $empBadge['label'] }}</span>
                        </div>
                    </div>
                    <span class="text-xs font-bold {{ $textColor }} flex-shrink-0">{{ $pct }}%</span>
                </div>
                <div class="w-full bg-gray-200 rounded-full h-2 mb-1">
                    <div class="{{ $barColor }} h-2 rounded-full" style="width:{{ min(100,$pct) }}%"></div>
                </div>
                <div class="flex justify-between text-xs mb-3">
                    <span class="{{ $textColor }} font-semibold">{{ $total }} units assigned</span>
                    <span class="text-gray-400">max {{ $max }}</span>
                </div>
                @if(!empty($tGrouped))
                <div class="space-y-1">
                    @foreach($tGrouped as $day => $times)
                    @php $dc = $panelDayColors[$day] ?? 'bg-indigo-500'; @endphp
                    <div class="flex items-start gap-1.5">
                        <span class="{{ $dc }} text-white text-xs font-bold px-1.5 py-0.5 rounded w-9 text-center flex-shrink-0 leading-4">{{ ucfirst($day) }}</span>
                        <div class="flex flex-wrap gap-1">
                            @foreach($times as $time)
                            <span class="text-xs bg-white border border-gray-200 text-gray-600 px-1.5 py-0.5 rounded leading-4">{{ $time }}</span>
                            @endforeach
                        </div>
                    </div>
                    @endforeach
                </div>
                @endif
                @if($pct >= 90)
                <div class="mt-2 text-xs text-red-500 font-medium flex items-center gap-1">
                    <i data-lucide="alert-triangle" class="w-3 h-3"></i> Overload
                </div>
                @endif
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Action Bar --}}
    <div class="bg-white rounded-2xl border border-gray-100 p-5 shadow-sm flex flex-wrap items-center gap-4">
        <div class="flex-1">
            <h3 class="font-semibold text-gray-900">SmartLoad Assignment Engine</h3>
            <p class="text-sm text-gray-500">Assigns {{ $subjects->count() }} unassigned subjects to {{ $teachers->count() }} teachers — expertise first, then available slots.</p>
        </div>
        <div class="flex items-center gap-3 flex-wrap">
            @if($stats['total'] > 0)
            <form method="POST" action="{{ route('assignment.clear') }}">
                @csrf @method('DELETE')
                <button type="submit" data-confirm="Clear ALL assignments?"
                        class="flex items-center gap-2 px-4 py-2.5 border border-red-200 text-red-600 hover:bg-red-50 rounded-xl text-sm font-medium transition-colors">
                    <i data-lucide="trash-2" class="w-4 h-4"></i> Clear All
                </button>
            </form>
            @endif
            <form method="POST" action="{{ route('assignment.generate') }}" data-loading id="ai-form">
                @csrf
                <button type="submit"
                        class="flex items-center gap-2 px-6 py-2.5 bg-primary-500 hover:bg-primary-600 text-white rounded-xl text-sm font-semibold transition-colors shadow-sm"
                        data-loading-text="Generating assignments...">
                    <i data-lucide="zap" class="w-4 h-4"></i> Run AI SmartLoad
                </button>
            </form>
        </div>
    </div>

    {{-- Search & Filter --}}
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
        <form method="GET" action="{{ route('assignment') }}" id="filter-form" class="flex flex-wrap items-center gap-3">
            <div class="flex-1 min-w-[200px] relative">
                <i data-lucide="search" class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Search teacher or subject..."
                       class="w-full pl-9 pr-4 py-2.5 text-sm border border-gray-200 rounded-xl bg-gray-50 focus:ring-2 focus:ring-primary-300 outline-none">
            </div>
            <select name="status" onchange="this.form.submit()"
                    class="text-sm border border-gray-200 rounded-xl px-3 py-2.5 bg-gray-50 outline-none text-gray-700">
                <option value="all"      {{ !request('status') || request('status')=='all'      ? 'selected' : '' }}>All Status</option>
                <option value="approved" {{ request('status')=='approved' ? 'selected' : '' }}>Assigned</option>
                <option value="flagged"  {{ request('status')=='flagged'  ? 'selected' : '' }}>Flagged</option>
                <option value="overload" {{ request('status')=='overload' ? 'selected' : '' }}>Overload Only</option>
            </select>
            <select name="match_type" onchange="this.form.submit()"
                    class="text-sm border border-gray-200 rounded-xl px-3 py-2.5 bg-gray-50 outline-none text-gray-700">
                <option value="all"             {{ !request('match_type') || request('match_type')=='all' ? 'selected' : '' }}>All Match Types</option>
                <option value="expertise"       {{ request('match_type')=='expertise'       ? 'selected' : '' }}>Expertise Match</option>
                <option value="availability"    {{ request('match_type')=='availability'    ? 'selected' : '' }}>Availability Match</option>
                <option value="manual_override" {{ request('match_type')=='manual_override' ? 'selected' : '' }}>Manual Override</option>
            </select>
            <button type="submit" class="flex items-center gap-2 px-4 py-2.5 bg-primary-500 hover:bg-primary-600 text-white rounded-xl text-sm font-medium transition-colors">
                <i data-lucide="search" class="w-4 h-4"></i> Search
            </button>
            @if(request('search') || (request('status') && request('status')!='all') || (request('match_type') && request('match_type')!='all'))
            <a href="{{ route('assignment') }}" class="flex items-center gap-1.5 px-4 py-2.5 border border-gray-200 text-gray-500 hover:bg-gray-50 rounded-xl text-sm transition-colors">
                <i data-lucide="x" class="w-4 h-4"></i> Clear
            </a>
            @endif
        </form>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- Assignment List grouped by teacher --}}
        <div class="lg:col-span-2 space-y-4">
            @if($pagedTeachers->isEmpty())
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm py-16 text-center text-gray-400">
                <i data-lucide="inbox" class="w-12 h-12 mx-auto mb-3 opacity-30"></i>
                <p class="text-sm font-medium">No assignments yet.</p>
                <p class="text-xs mt-1">Upload CSV files then click <strong>Run AI SmartLoad</strong>.</p>
                <a href="{{ route('upload') }}" class="mt-4 inline-flex items-center gap-1.5 text-primary-500 hover:underline text-sm font-medium">
                    <i data-lucide="upload-cloud" class="w-4 h-4"></i> Upload Files
                </a>
            </div>
            @else
            <div class="flex items-center justify-between">
                <span class="text-sm text-gray-500">Showing {{ $pagedTeachers->count() }} of {{ $pagedTeachers->total() }} professors</span>
                <span class="text-xs text-gray-400 bg-white border border-gray-100 px-3 py-1 rounded-full">Page {{ $pagedTeachers->currentPage() }} of {{ $pagedTeachers->lastPage() }}</span>
            </div>

            @foreach($pagedTeachers as $t)
            @php
                $tPct = $t->load_percentage;
                $tBar = $tPct >= 90 ? 'bg-red-500' : ($tPct >= 75 ? 'bg-yellow-500' : 'bg-green-500');
                $tTxt = $tPct >= 90 ? 'text-red-600' : ($tPct >= 75 ? 'text-yellow-600' : 'text-green-600');
                $avail = $t->availability ?? [];
                $avDayColors = [
                    'mon'=>['pill'=>'bg-blue-500',   'time'=>'bg-blue-50 text-blue-700 border-blue-200'],
                    'tue'=>['pill'=>'bg-violet-500', 'time'=>'bg-violet-50 text-violet-700 border-violet-200'],
                    'wed'=>['pill'=>'bg-emerald-500','time'=>'bg-emerald-50 text-emerald-700 border-emerald-200'],
                    'thu'=>['pill'=>'bg-fuchsia-500','time'=>'bg-fuchsia-50 text-fuchsia-700 border-fuchsia-200'],
                    'fri'=>['pill'=>'bg-rose-500',   'time'=>'bg-rose-50 text-rose-700 border-rose-200'],
                    'sat'=>['pill'=>'bg-orange-500', 'time'=>'bg-orange-50 text-orange-700 border-orange-200'],
                    'sun'=>['pill'=>'bg-red-600',    'time'=>'bg-red-50 text-red-700 border-red-200'],
                ];
                $empBadge = match($t->employment_type ?? 'full_time') {
                    'full_time'      => 'bg-blue-400 text-white',
                    'part_time_load' => 'bg-violet-400 text-white',
                    'part_time'      => 'bg-gray-400 text-white',
                    default          => 'bg-gray-400 text-white',
                };
                $empLabel = match($t->employment_type ?? 'full_time') {
                    'full_time'      => '● Full Time',
                    'part_time_load' => '◑ Part Time Load',
                    'part_time'      => '○ Part Time',
                    default          => '○ Part Time',
                };
            @endphp
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                {{-- Teacher Header --}}
                <div class="bg-primary-500 px-5 py-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <div class="text-white font-semibold">{{ $t->name }}</div>
                                <span class="text-xs font-bold px-2 py-0.5 rounded-full {{ $empBadge }}">{{ $empLabel }}</span>
                            </div>
                            <div class="text-white/70 text-xs mt-0.5">{{ $t->employee_id }} · {{ $t->department }}</div>
                            @if(!empty($t->expertise))
                            <div class="flex flex-wrap gap-1 mt-1.5">
                                @foreach(array_slice($t->expertise,0,4) as $exp)
                                <span class="text-xs bg-white/20 text-white px-2 py-0.5 rounded-md">{{ $exp }}</span>
                                @endforeach
                            </div>
                            @endif
                        </div>
                        <div class="text-right flex-shrink-0">
                            <div class="text-white font-bold text-lg">{{ $t->total_assigned_units }}<span class="text-white/60 text-sm font-normal">/{{ $t->max_units }}</span></div>
                            <div class="text-white/60 text-xs">units</div>
                            <div class="mt-1 w-24 bg-white/20 rounded-full h-1.5">
                                <div class="{{ $tBar }} h-1.5 rounded-full" style="width:{{ min(100,$tPct) }}%"></div>
                            </div>
                            <div class="{{ $tTxt }} bg-white text-xs font-bold px-2 py-0.5 rounded-full mt-1 inline-block">{{ $tPct }}%</div>
                        </div>
                    </div>
                </div>

                {{-- Subjects Table --}}
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-50 bg-gray-50/50">
                                <th class="text-left py-2.5 px-5 font-medium text-gray-500 text-xs">Subject</th>
                                <th class="text-left py-2.5 px-4 font-medium text-gray-500 text-xs">Units</th>
                                <th class="text-left py-2.5 px-4 font-medium text-gray-500 text-xs">Schedule</th>
                                <th class="text-left py-2.5 px-4 font-medium text-gray-500 text-xs">Match</th>
                                <th class="text-left py-2.5 px-4 font-medium text-gray-500 text-xs">Status</th>
                                <th class="text-left py-2.5 px-4 font-medium text-gray-500 text-xs">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            @foreach($t->activeAssignments as $assignment)
                            <tr class="{{ $assignment->is_overload ? 'bg-red-50/40' : '' }} hover:bg-gray-50/50 transition-colors">
                                <td class="py-3 px-5">
                                    <div class="font-medium text-gray-900">{{ $assignment->subject->name ?? 'N/A' }}</div>
                                    <div class="text-xs text-gray-400 font-mono">{{ $assignment->subject->code ?? '' }}</div>
                                </td>
                                <td class="py-3 px-4">
                                    <span class="bg-gray-100 text-gray-700 font-bold text-xs px-2.5 py-1 rounded-lg">
                                        {{ $assignment->units }}<span class="font-normal text-gray-400"> u</span>
                                    </span>
                                </td>
                                <td class="py-3 px-4">
                                    @if($assignment->assigned_day && $assignment->assigned_time)
                                    @php
                                        $dk = strtolower($assignment->assigned_day);
                                        $dc = $avDayColors[$dk] ?? ['pill'=>'bg-gray-400','time'=>'bg-gray-50 text-gray-600 border-gray-200'];
                                    @endphp
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="{{ $dc['pill'] }} text-white text-xs font-bold px-2 py-0.5 rounded-md leading-5">{{ $assignment->assigned_day }}</span>
                                        <span class="inline-flex items-center gap-1 text-xs font-semibold border px-2 py-0.5 rounded-md leading-5 {{ $dc['time'] }}">
                                            <i data-lucide="clock" class="w-3 h-3"></i>{{ $assignment->assigned_time }}
                                        </span>
                                    </div>
                                    @else
                                    <span class="text-xs text-gray-300 italic">Not set</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4">
                                    <span class="px-2 py-0.5 rounded-md text-xs font-semibold
                                        {{ $assignment->match_type === 'expertise' ? 'badge-expertise' :
                                           ($assignment->match_type === 'manual_override' ? 'badge-manual' : 'badge-availability') }}">
                                        {{ $assignment->match_score }}/100
                                    </span>
                                    <div class="text-xs text-gray-400 mt-0.5">{{ $assignment->match_type_label }}</div>
                                </td>
                                <td class="py-3 px-4">
                                    @if($assignment->is_overload)
                                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-700">OVERLOAD</span>
                                    @elseif($assignment->match_type === 'manual_override')
                                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-purple-100 text-purple-700">OVERRIDE</span>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-700">ASSIGNED</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4">
                                    <div class="flex items-center gap-1.5">
                                        <button onclick="showRationale('{{ addslashes($assignment->rationale ?? 'No rationale.') }}')"
                                                class="p-1.5 rounded-lg bg-gray-50 text-gray-500 hover:bg-gray-100 transition-colors" title="View rationale">
                                            <i data-lucide="info" class="w-3.5 h-3.5"></i>
                                        </button>
                                        <button type="button"
                                                onclick="confirmDelete({{ $assignment->id }}, '{{ addslashes($assignment->subject->name ?? 'this subject') }}', '{{ addslashes($t->name) }}')"
                                                class="p-1.5 rounded-lg bg-red-50 text-red-400 hover:bg-red-100 hover:text-red-600 transition-colors" title="Remove subject">
                                            <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @endforeach

            {{-- Pagination --}}
            @if($pagedTeachers->hasPages())
            <div class="flex items-center justify-center gap-1 pt-2">
                @if($pagedTeachers->onFirstPage())
                <span class="w-9 h-9 flex items-center justify-center rounded-xl bg-gray-100 text-gray-300 cursor-not-allowed"><i data-lucide="chevron-left" class="w-4 h-4"></i></span>
                @else
                <a href="{{ $pagedTeachers->previousPageUrl() }}" class="w-9 h-9 flex items-center justify-center rounded-xl border border-gray-200 text-gray-500 hover:bg-gray-50 transition-colors"><i data-lucide="chevron-left" class="w-4 h-4"></i></a>
                @endif
                @foreach($pagedTeachers->getUrlRange(1, $pagedTeachers->lastPage()) as $page => $url)
                    @if($page == $pagedTeachers->currentPage())
                        <span class="w-9 h-9 flex items-center justify-center rounded-xl bg-primary-500 text-white text-sm font-semibold">{{ $page }}</span>
                    @elseif($page == 1 || $page == $pagedTeachers->lastPage() || abs($page - $pagedTeachers->currentPage()) <= 1)
                        <a href="{{ $url }}" class="w-9 h-9 flex items-center justify-center rounded-xl border border-gray-200 text-gray-600 hover:bg-gray-50 text-sm transition-colors">{{ $page }}</a>
                    @elseif(abs($page - $pagedTeachers->currentPage()) == 2)
                        <span class="w-9 h-9 flex items-center justify-center text-gray-400 text-sm">…</span>
                    @endif
                @endforeach
                @if($pagedTeachers->hasMorePages())
                <a href="{{ $pagedTeachers->nextPageUrl() }}" class="w-9 h-9 flex items-center justify-center rounded-xl border border-gray-200 text-gray-500 hover:bg-gray-50 transition-colors"><i data-lucide="chevron-right" class="w-4 h-4"></i></a>
                @else
                <span class="w-9 h-9 flex items-center justify-center rounded-xl bg-gray-100 text-gray-300 cursor-not-allowed"><i data-lucide="chevron-right" class="w-4 h-4"></i></span>
                @endif
            </div>
            @endif
            @endif
        </div>

        {{-- Right Panel --}}
        <div class="space-y-6">

            {{-- Faculty Availability --}}
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
                <div class="flex items-center gap-2 mb-3">
                    <i data-lucide="calendar-check" class="w-5 h-5 text-primary-500"></i>
                    <h3 class="font-semibold text-gray-900">Faculty Availability</h3>
                </div>
                <div class="space-y-3 max-h-80 overflow-y-auto pr-1">
                    @php $pdc=['mon'=>'bg-blue-500','tue'=>'bg-violet-500','wed'=>'bg-emerald-500','thu'=>'bg-fuchsia-500','fri'=>'bg-rose-500','sat'=>'bg-orange-500','sun'=>'bg-red-600']; @endphp
                    @foreach($teachers as $t)
                    @php
                        $avail=$t->availability??[]; $pct=$t->load_percentage;
                        $bc=$pct>=90?'bg-red-400':($pct>=75?'bg-yellow-400':'bg-green-400');
                        $tc=$pct>=90?'text-red-600':($pct>=75?'text-yellow-600':'text-green-600');
                        $used=\App\Models\Assignment::where('teacher_id',$t->id)->whereNotNull('assigned_day')->whereNotNull('assigned_time')->get()->mapWithKeys(fn($a)=>[strtolower($a->assigned_day).'_'.$a->assigned_time=>$a->subject->name??'?'])->toArray();
                        $tg=[];
                        foreach($avail as $s){$s=trim($s);if(str_contains($s,':')){$cp=strpos($s,':');$d=strtolower(trim(substr($s,0,$cp)));$tm=trim(substr($s,$cp+1));$tg[$d][]=$tm;}}
                    @endphp
                    <div class="p-3 rounded-xl bg-gray-50 border border-gray-100">
                        <div class="flex items-center justify-between mb-1">
                            <div>
                                <div class="text-xs font-semibold text-gray-800">{{ $t->name }}</div>
                                <div class="text-xs text-gray-400">{{ $t->department }}</div>
                            </div>
                            <span class="text-xs font-bold {{ $tc }}">{{ $t->total_assigned_units }}/{{ $t->max_units }}</span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-1.5 mb-2"><div class="{{ $bc }} h-1.5 rounded-full" style="width:{{ min(100,$pct) }}%"></div></div>
                        @foreach($tg as $day=>$times)
                        @php $dc=$pdc[$day]??'bg-indigo-500'; @endphp
                        @foreach($times as $time)
                        @php $sk=$day.'_'.$time; $isUsed=isset($used[$sk]); @endphp
                        <div class="flex items-start gap-1.5 mb-1">
                            <span class="{{ $dc }} text-white text-xs font-bold px-1.5 py-0.5 rounded w-9 text-center flex-shrink-0 leading-4">{{ ucfirst($day) }}</span>
                            <div class="flex flex-col gap-0.5">
                                @if($isUsed)
                                <span class="inline-flex items-center gap-1 text-xs bg-primary-100 text-primary-700 border border-primary-200 px-1.5 py-0.5 rounded leading-4">
                                    <i data-lucide="check" class="w-2.5 h-2.5"></i><span class="truncate max-w-[90px]">{{ $time }}</span>
                                </span>
                                <span class="inline-flex items-center gap-1 text-xs bg-white border border-primary-100 text-primary-600 px-1.5 py-0.5 rounded leading-4 font-medium">
                                    <i data-lucide="book-open" class="w-2.5 h-2.5 flex-shrink-0"></i>
                                    <span class="truncate max-w-[90px]">{{ $used[$sk] }}</span>
                                </span>
                                @else
                                <span class="text-xs bg-white border border-gray-200 text-gray-400 px-1.5 py-0.5 rounded leading-4">{{ $time }} · Free</span>
                                @endif
                            </div>
                        </div>
                        @endforeach
                        @endforeach
                    </div>
                    @endforeach
                </div>
            </div>

            {{-- Assign Subject to a Professor --}}
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
                <div class="flex items-center gap-2 mb-1">
                    <i data-lucide="user-plus" class="w-5 h-5 text-primary-500"></i>
                    <h3 class="font-semibold text-gray-900">Assign Subject to a Professor</h3>
                </div>
                <p class="text-xs text-gray-500 mb-4">Manually assign subjects to a professor. Subjects will be added to their existing teaching load.</p>

                <form method="POST" action="{{ route('assignment.override') }}" data-loading id="override-form">
                    @csrf
                    <div class="space-y-4">

                        {{-- Step 1 --}}
                        <div class="p-3 bg-gray-50 rounded-xl border border-gray-100">
                            <div class="flex items-center gap-2 mb-2">
                                <span class="w-5 h-5 rounded-full bg-primary-500 text-white text-xs font-bold flex items-center justify-center flex-shrink-0">1</span>
                                <label class="text-sm font-semibold text-gray-700">Choose a Professor</label>
                            </div>
                            <select name="teacher_id" id="override-teacher" required
                                    onchange="loadTeacherSlots(this); checkUnitLimit()"
                                    class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 focus:ring-2 focus:ring-primary-300 outline-none bg-white text-gray-800">
                                <option value="">Select a professor...</option>
                                @foreach($teachers as $teacher)
                                <option value="{{ $teacher->id }}"
                                        data-availability="{{ json_encode($teacher->availability ?? []) }}"
                                        data-current-units="{{ $teacher->total_assigned_units }}"
                                        data-max-units="{{ $teacher->max_units }}"
                                        data-subjects="{{ json_encode($teacher->activeAssignments->pluck('subject_id')->toArray()) }}">
                                    {{ $teacher->name }} ({{ $teacher->employment_label }}) — {{ $teacher->total_assigned_units }}/{{ $teacher->max_units }} units
                                </option>
                                @endforeach
                            </select>
                        </div>

                        {{-- Step 2 --}}
                        <div class="p-3 bg-gray-50 rounded-xl border border-gray-100">
                            <div class="flex items-center gap-2 mb-2">
                                <span class="w-5 h-5 rounded-full bg-primary-500 text-white text-xs font-bold flex items-center justify-center flex-shrink-0">2</span>
                                <label class="text-sm font-semibold text-gray-700">Choose Subject(s)</label>
                            </div>
                            <p class="text-xs text-gray-400 mb-3">Click <strong>+ Add Subject</strong> to pick a subject and set its day and time.</p>

                            <div id="subject-rows" class="space-y-2 mb-2"></div>

                            <button type="button" onclick="addSubjectRow()"
                                    class="w-full flex items-center justify-center gap-2 py-2.5 border-2 border-dashed border-primary-300 text-primary-600 rounded-xl hover:bg-primary-50 hover:border-primary-400 transition-all text-sm font-semibold">
                                <i data-lucide="plus-circle" class="w-4 h-4"></i> Add Subject
                            </button>

                            {{-- Unit limit warning --}}
                            <div id="unit-limit-warning" class="mt-2 hidden">
                                <div class="flex items-start gap-1.5 p-2.5 bg-red-50 border border-red-200 rounded-lg text-xs text-red-700">
                                    <i data-lucide="alert-triangle" class="w-3.5 h-3.5 flex-shrink-0 mt-0.5"></i>
                                    <span id="unit-limit-msg"></span>
                                </div>
                            </div>

                            <datalist id="time-suggestions"></datalist>
                            <p class="text-xs text-gray-400 mt-2" id="slot-hint"></p>
                            <div id="subject-already" class="mt-2 hidden">
                                <div class="flex items-start gap-1.5 p-2.5 bg-orange-50 border border-orange-200 rounded-lg text-xs text-orange-700">
                                    <i data-lucide="alert-circle" class="w-3.5 h-3.5 flex-shrink-0 mt-0.5"></i>
                                    <span id="subject-already-msg"></span>
                                </div>
                            </div>
                            <div id="slot-conflict" class="mt-2 hidden">
                                <div class="flex items-start gap-1.5 p-2.5 bg-red-50 border border-red-200 rounded-lg text-xs text-red-700">
                                    <i data-lucide="alert-circle" class="w-3.5 h-3.5 flex-shrink-0 mt-0.5"></i>
                                    <span id="slot-conflict-msg"></span>
                                </div>
                            </div>
                            <div id="slot-ok" class="mt-2 hidden">
                                <div class="flex items-center gap-1.5 p-2.5 bg-green-50 border border-green-200 rounded-lg text-xs text-green-700">
                                    <i data-lucide="check-circle" class="w-3.5 h-3.5 flex-shrink-0"></i>
                                    <span>Schedule slot is available ✓</span>
                                </div>
                            </div>
                        </div>

                        {{-- Step 3 --}}
                        <div class="p-3 bg-gray-50 rounded-xl border border-gray-100">
                            <div class="flex items-center gap-2 mb-2">
                                <span class="w-5 h-5 rounded-full bg-primary-500 text-white text-xs font-bold flex items-center justify-center flex-shrink-0">3</span>
                                <label class="text-sm font-semibold text-gray-700">Reason <span class="text-red-400">*</span></label>
                            </div>
                            <textarea name="override_reason" rows="2" required
                                      placeholder="e.g. Professor requested this subject / Filling a vacant slot"
                                      class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 focus:ring-2 focus:ring-primary-300 outline-none bg-white text-gray-800 resize-none"></textarea>
                        </div>

                        <button type="submit" id="override-submit"
                                class="w-full bg-primary-500 hover:bg-primary-600 text-white font-semibold py-3 rounded-xl transition-colors text-sm flex items-center justify-center gap-2"
                                data-loading-text="Saving...">
                            <i data-lucide="save" class="w-4 h-4"></i> Save Assignment
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- Hidden subject options for JS cloning --}}
<select id="subject-options-template" class="hidden">
    <option value="">-- Select a subject --</option>
    @foreach(\App\Models\Subject::orderBy('name')->get() as $s)
    <option value="{{ $s->id }}" data-units="{{ $s->units }}">{{ $s->name }} ({{ $s->units }} units)</option>
    @endforeach
</select>

{{-- Rationale Modal --}}
<div id="rationale-modal" class="hidden fixed inset-0 bg-black/30 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full p-6">
        <div class="flex items-center gap-2 mb-4">
            <i data-lucide="brain-circuit" class="w-5 h-5 text-primary-500"></i>
            <h4 class="font-semibold text-gray-900">Assignment Rationale</h4>
        </div>
        <p id="rationale-text" class="text-sm text-gray-700 leading-relaxed bg-gray-50 p-4 rounded-xl"></p>
        <button onclick="document.getElementById('rationale-modal').classList.add('hidden')"
                class="mt-5 w-full py-2.5 border border-gray-200 rounded-xl text-sm text-gray-600 hover:bg-gray-50 transition-colors">Close</button>
    </div>
</div>

{{-- Delete Confirmation Modal --}}
<div id="delete-modal" class="hidden fixed inset-0 bg-black/30 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-sm w-full p-6">
        <div class="flex items-center gap-3 mb-4">
            <div class="bg-red-100 p-2 rounded-xl"><i data-lucide="trash-2" class="w-4 h-4 text-red-600"></i></div>
            <h4 class="font-semibold text-gray-900">Remove Subject?</h4>
        </div>
        <p class="text-sm text-gray-500 mb-1">You're about to remove:</p>
        <p id="delete-subject-name" class="text-sm font-semibold text-gray-900 mb-1"></p>
        <p class="text-sm text-gray-500 mb-5">from <span id="delete-teacher-name" class="font-medium text-gray-800"></span>. The subject will return to <span class="font-medium text-yellow-600">unassigned</span>.</p>
        <div class="flex gap-3">
            <button type="button" onclick="document.getElementById('delete-modal').classList.add('hidden')"
                    class="flex-1 py-2.5 border border-gray-200 rounded-xl text-sm text-gray-600 hover:bg-gray-50">Cancel</button>
            <form id="delete-form" method="POST" class="flex-1">
                @csrf @method('DELETE')
                <button type="submit" class="w-full py-2.5 bg-red-500 hover:bg-red-600 text-white rounded-xl text-sm font-semibold">Yes, Remove</button>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function showRationale(text) {
    document.getElementById('rationale-text').textContent = text;
    document.getElementById('rationale-modal').classList.remove('hidden');
}
document.getElementById('rationale-modal')?.addEventListener('click', function(e) {
    if (e.target === this) this.classList.add('hidden');
});
function confirmDelete(id, subj, teacher) {
    document.getElementById('delete-subject-name').textContent = subj;
    document.getElementById('delete-teacher-name').textContent = teacher;
    document.getElementById('delete-form').action = `/assignment/${id}`;
    document.getElementById('delete-modal').classList.remove('hidden');
    lucide.createIcons();
}
document.getElementById('delete-modal')?.addEventListener('click', function(e) {
    if (e.target === this) this.classList.add('hidden');
});
document.querySelector('#filter-form input[name="search"]')?.addEventListener('keydown', function(e) {
    if (e.key === 'Enter') { e.preventDefault(); this.closest('form').submit(); }
});

let currentTeacherUsed = {};

function loadTeacherSlots(select) {
    const opt      = select.options[select.selectedIndex];
    const datalist = document.getElementById('time-suggestions');
    const hint     = document.getElementById('slot-hint');

    datalist.innerHTML = '';
    currentTeacherUsed = {};
    clearConflict();

    if (!opt || !opt.value) { hint.textContent = ''; return; }

    hint.textContent = 'Loading schedule...';

    let avail = [];
    try { avail = JSON.parse(opt.dataset.availability || '[]'); } catch(e) {}
    const times = new Set();
    avail.forEach(s => { const ci = s.indexOf(':'); if (ci > -1) times.add(s.substring(ci+1).trim()); });
    times.forEach(t => { const o = document.createElement('option'); o.value = t; datalist.appendChild(o); });

    fetch(`/api/teacher-used-slots/${opt.value}`)
        .then(r => r.json())
        .then(data => {
            currentTeacherUsed = data;
            const used = Object.keys(data).length;
            const free = times.size - used;
            hint.textContent = used > 0
                ? `This professor has ${used} occupied slot(s) and ${free} free slot(s).`
                : `This professor has ${times.size} available slot(s).`;
        })
        .catch(() => {
            currentTeacherUsed = {};
            hint.textContent = `${times.size} slot(s) available.`;
        });
}

function clearConflict() {
    document.getElementById('slot-conflict')?.classList.add('hidden');
    document.getElementById('slot-ok')?.classList.add('hidden');
    document.getElementById('subject-already')?.classList.add('hidden');
    document.getElementById('unit-limit-warning')?.classList.add('hidden');
    const btn = document.getElementById('override-submit');
    if (btn) btn.disabled = false;
}

// Check total units of all selected subjects against the professor's remaining capacity
function checkUnitLimit() {
    const teacherSelect = document.getElementById('override-teacher');
    const warning       = document.getElementById('unit-limit-warning');
    const warningMsg    = document.getElementById('unit-limit-msg');
    const submitBtn     = document.getElementById('override-submit');

    warning.classList.add('hidden');
    if (submitBtn) submitBtn.disabled = false;

    const teacherOpt = teacherSelect?.options[teacherSelect.selectedIndex];
    if (!teacherOpt?.value) return;

    const currentUnits = parseInt(teacherOpt.dataset.currentUnits ?? 0);
    const maxUnits     = parseInt(teacherOpt.dataset.maxUnits ?? 0);
    const remaining    = maxUnits - currentUnits;

    // Sum units from every subject row that has a selection
    let selectedUnits = 0;
    document.querySelectorAll('#subject-rows select[name="subject_id[]"]').forEach(sel => {
        const opt = sel.options[sel.selectedIndex];
        if (opt?.value) selectedUnits += parseInt(opt.dataset.units ?? 0);
    });

    if (selectedUnits === 0) return;

    const newTotal = currentUnits + selectedUnits;

    if (newTotal > maxUnits) {
        const profName = teacherOpt.text.split('(')[0].trim();
        warningMsg.textContent =
            `Cannot save — ${profName} is at ${currentUnits}/${maxUnits} units. `
            + `The selected subject(s) add ${selectedUnits} unit${selectedUnits !== 1 ? 's' : ''}, `
            + `but only ${remaining} unit${remaining !== 1 ? 's' : ''} remain. `
            + `Total would reach ${newTotal}, exceeding the ${maxUnits}-unit limit.`;
        warning.classList.remove('hidden');
        if (submitBtn) submitBtn.disabled = true;
        lucide.createIcons();
    }
}

function addSubjectRow() {
    const container = document.getElementById('subject-rows');
    const count     = container.querySelectorAll('.subject-row').length + 1;
    const tpl       = document.getElementById('subject-options-template');
    const opts      = tpl ? tpl.innerHTML : '';
    const days      = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];

    const row = document.createElement('div');
    row.className = 'subject-row bg-white border border-gray-200 rounded-xl overflow-hidden';
    row.innerHTML = `
        <div class="px-3 py-2 bg-primary-500 flex items-center justify-between">
            <span class="row-num text-xs font-bold text-white">Subject ${count}</span>
            <button type="button" onclick="removeSubjectRow(this)"
                    class="text-white/70 hover:text-white text-xs flex items-center gap-1 transition-colors">
                <i data-lucide="x" class="w-3 h-3"></i> Remove
            </button>
        </div>
        <div class="p-3 space-y-2">
            <select name="subject_id[]" required onchange="checkSubjectDuplicate(this); checkUnitLimit()"
                    class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 focus:ring-2 focus:ring-primary-300 outline-none bg-gray-50 text-gray-800">
                ${opts}
            </select>
            <div class="grid grid-cols-2 gap-2">
                <select name="assigned_day[]"
                        class="text-sm border border-gray-200 rounded-xl px-3 py-2.5 focus:ring-2 focus:ring-primary-300 outline-none bg-gray-50 text-gray-700">
                    <option value="">Day (optional)</option>
                    ${days.map(d => `<option value="${d}">${d}</option>`).join('')}
                </select>
                <input type="text" name="assigned_time[]"
                       list="time-suggestions"
                       placeholder="e.g. 7:30AM-9:00AM"
                       autocomplete="off"
                       oninput="checkSlotConflict(this)"
                       class="text-sm border border-gray-200 rounded-xl px-3 py-2.5 focus:ring-2 focus:ring-primary-300 outline-none bg-gray-50 text-gray-800">
            </div>
        </div>
    `;
    container.appendChild(row);
    lucide.createIcons();
}

function removeSubjectRow(btn) {
    btn.closest('.subject-row').remove();
    document.querySelectorAll('#subject-rows .subject-row').forEach((r, i) => {
        const lbl = r.querySelector('.row-num');
        if (lbl) lbl.textContent = 'Subject ' + (i + 1);
    });
    checkUnitLimit(); // re-check after removing a row
}

function checkSubjectDuplicate(select) {
    const subjectId   = select.value;
    const profSelect  = document.getElementById('override-teacher');
    const profOpt     = profSelect?.options[profSelect.selectedIndex];
    const warningEl   = document.getElementById('subject-already');
    const warningMsg  = document.getElementById('subject-already-msg');
    const submitBtn   = document.getElementById('override-submit');

    warningEl?.classList.add('hidden');
    if (submitBtn) submitBtn.disabled = false;

    if (!subjectId || !profOpt?.value) return;

    let assignedSubjects = [];
    try { assignedSubjects = JSON.parse(profOpt.dataset.subjects || '[]'); } catch(e) {}

    if (assignedSubjects.includes(parseInt(subjectId))) {
        const profName  = profOpt.text.split('(')[0].trim();
        const subjName  = select.options[select.selectedIndex]?.text.split('(')[0].trim();
        warningMsg.textContent = `${profName} already has "${subjName}" in their teaching load. Please choose a different subject.`;
        warningEl?.classList.remove('hidden');
        if (submitBtn) submitBtn.disabled = true;
        lucide.createIcons();
    }
}

function checkSlotConflict(input) {
    const row       = input.closest('.subject-row');
    const daySelect = row?.querySelector('select[name="assigned_day[]"]');
    const day       = daySelect ? daySelect.value : '';
    const time      = input.value.trim();
    const conflict  = document.getElementById('slot-conflict');
    const ok        = document.getElementById('slot-ok');
    const submitBtn = document.getElementById('override-submit');

    conflict?.classList.add('hidden');
    ok?.classList.add('hidden');
    if (submitBtn) submitBtn.disabled = false;

    if (!day || !time || time.length < 4) return;

    const prof = document.getElementById('override-teacher');
    if (!prof?.value) return;

    const slotKey = day.toLowerCase() + '_' + time;

    if (currentTeacherUsed[slotKey]) {
        const subjName = currentTeacherUsed[slotKey];
        const profName = prof.options[prof.selectedIndex]?.text.split('(')[0].trim();
        document.getElementById('slot-conflict-msg').textContent =
            `${profName} already has "${subjName}" on ${day} at ${time}. Please choose a different day or time.`;
        conflict?.classList.remove('hidden');
        if (submitBtn) submitBtn.disabled = true;
    } else {
        ok?.classList.remove('hidden');
    }
    lucide.createIcons();
}
</script>
@endpush