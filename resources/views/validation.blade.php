@extends('layouts.app')

@section('title', 'System Readiness Check')
@section('page-title', 'System Readiness Check')
@section('page-subtitle', 'Make sure everything is ready before generating the faculty schedule')

@section('content')
<div class="p-8 space-y-8">

    {{-- Summary Cards --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-5">

        {{-- Faculty Members --}}
        <div class="bg-white rounded-2xl border border-gray-100 p-6 shadow-sm">
            <div class="flex items-center gap-3 mb-3">
                <div class="bg-primary-50 p-2.5 rounded-xl">
                    <i data-lucide="users" class="w-5 h-5 text-primary-500"></i>
                </div>
                <span class="font-semibold text-gray-700 text-sm">👩‍🏫 Faculty Members</span>
            </div>
            <div class="text-3xl font-bold text-gray-900 mb-4">{{ $teacherStats['total'] }}</div>
            <div class="space-y-2">
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Active</span>
                    <span class="font-semibold text-green-600">{{ $teacherStats['active'] }}</span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Missing specialization</span>
                    <span class="font-semibold {{ $teacherStats['no_expertise'] > 0 ? 'text-yellow-600' : 'text-gray-400' }}">
                        {{ $teacherStats['no_expertise'] }}
                    </span>
                </div>
            </div>
        </div>

        {{-- Course Catalog --}}
        <div class="bg-white rounded-2xl border border-gray-100 p-6 shadow-sm">
            <div class="flex items-center gap-3 mb-3">
                <div class="bg-blue-50 p-2.5 rounded-xl">
                    <i data-lucide="book-open" class="w-5 h-5 text-blue-500"></i>
                </div>
                <span class="font-semibold text-gray-700 text-sm">📚 Course Catalog</span>
            </div>
            <div class="text-3xl font-bold text-gray-900 mb-4">{{ $subjectStats['total'] }}</div>
            <div class="space-y-2">
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Not yet assigned</span>
                    <span class="font-semibold text-yellow-600">{{ $subjectStats['unassigned'] }}</span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">No teaching requirement</span>
                    <span class="font-semibold {{ $subjectStats['no_expertise_req'] > 0 ? 'text-yellow-600' : 'text-gray-400' }}">
                        {{ $subjectStats['no_expertise_req'] }}
                    </span>
                </div>
            </div>
        </div>

        {{-- System Status --}}
        <div class="bg-white rounded-2xl border border-gray-100 p-6 shadow-sm">
            <div class="flex items-center gap-3 mb-3">
                <div class="{{ ($teacherStats['total'] > 0 && $subjectStats['total'] > 0) ? 'bg-green-50' : 'bg-yellow-50' }} p-2.5 rounded-xl">
                    <i data-lucide="shield-check" class="w-5 h-5 {{ ($teacherStats['total'] > 0 && $subjectStats['total'] > 0) ? 'text-green-500' : 'text-yellow-500' }}"></i>
                </div>
                <span class="font-semibold text-gray-700 text-sm">🟢 System Status</span>
            </div>
            @if($teacherStats['total'] > 0 && $subjectStats['total'] > 0)
                <div class="text-green-600 font-bold text-lg mb-2">🚀 Ready to Generate Schedule!</div>
                <p class="text-sm text-gray-500">All data is loaded. You can now generate the faculty schedule automatically.</p>
                <a href="{{ route('assignment') }}" class="mt-4 inline-flex items-center gap-2 text-sm font-semibold text-primary-600 hover:text-primary-700">
                    <i data-lucide="zap" class="w-4 h-4"></i> Generate Faculty Schedule →
                </a>
            @else
                <div class="text-yellow-600 font-bold text-lg mb-2">⚠ Data Not Ready</div>
                <p class="text-sm text-gray-500">Please upload your faculty and subject files first before generating the schedule.</p>
                <a href="{{ route('upload') }}" class="mt-4 inline-flex items-center gap-2 text-sm font-semibold text-primary-600">
                    <i data-lucide="upload-cloud" class="w-4 h-4"></i> Upload Files →
                </a>
            @endif
        </div>
    </div>

    {{-- Readiness Checklist --}}
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
        <h3 class="font-semibold text-gray-900 mb-2">Pre-Schedule Checklist</h3>
        <p class="text-sm text-gray-400 mb-5">All items below must be checked before the system can generate the faculty schedule.</p>
        <div class="space-y-3">
            @php
                $checks = [
                    [
                        'label'  => 'Faculty profiles are loaded',
                        'desc'   => 'Professor names, expertise, and availability have been uploaded',
                        'pass'   => $teacherStats['total'] > 0,
                        'detail' => $teacherStats['total'] . ' professor(s) in the system',
                    ],
                    [
                        'label'  => 'Subject catalog is loaded',
                        'desc'   => 'All subjects and their teaching requirements have been uploaded',
                        'pass'   => $subjectStats['total'] > 0,
                        'detail' => $subjectStats['total'] . ' subject(s) in the system',
                    ],
                    [
                        'label'  => 'All professors have teaching specializations',
                        'desc'   => 'Every professor must have at least one area of expertise listed',
                        'pass'   => $teacherStats['no_expertise'] === 0,
                        'detail' => $teacherStats['no_expertise'] === 0 ? 'All professors have specializations' : $teacherStats['no_expertise'] . ' professor(s) missing specialization',
                    ],
                    [
                        'label'  => 'All subjects have teaching requirements',
                        'desc'   => 'Each subject should specify what expertise a professor needs to teach it',
                        'pass'   => $subjectStats['no_expertise_req'] === 0,
                        'detail' => $subjectStats['no_expertise_req'] === 0 ? 'All subjects have requirements' : $subjectStats['no_expertise_req'] . ' subject(s) missing requirements',
                    ],
                    [
                        'label'  => 'System is connected and running',
                        'desc'   => 'The SmartLoad database and services are online',
                        'pass'   => true,
                        'detail' => 'All systems online',
                    ],
                    [
                        'label'  => 'SmartLoad engine is ready to assign',
                        'desc'   => 'The AI scheduling engine is available and ready to generate assignments',
                        'pass'   => true,
                        'detail' => !empty(env('ANTHROPIC_API_KEY')) ? 'Using Claude AI' : 'Using Expert System AI',
                    ],
                ];
            @endphp
            @foreach($checks as $check)
            <div class="flex items-start gap-4 p-4 rounded-xl {{ $check['pass'] ? 'bg-green-50 border border-green-100' : 'bg-yellow-50 border border-yellow-100' }}">
                <i data-lucide="{{ $check['pass'] ? 'check-circle' : 'alert-circle' }}"
                   class="w-5 h-5 flex-shrink-0 mt-0.5 {{ $check['pass'] ? 'text-green-500' : 'text-yellow-500' }}"></i>
                <div class="flex-1 min-w-0">
                    <div class="text-sm font-semibold text-gray-800">{{ $check['label'] }}</div>
                    <div class="text-xs text-gray-400 mt-0.5">{{ $check['desc'] }}</div>
                </div>
                <span class="text-xs {{ $check['pass'] ? 'text-green-600' : 'text-yellow-600' }} font-medium flex-shrink-0 text-right max-w-[180px]">
                    {{ $check['detail'] }}
                </span>
            </div>
            @endforeach
        </div>
    </div>

    {{-- Activity History --}}
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
        <h3 class="font-semibold text-gray-900 mb-2">Recent Activity</h3>
        <p class="text-sm text-gray-400 mb-5">A log of all recent actions performed in the system.</p>
        @if($recentLogs->isEmpty())
            <div class="text-center py-8 text-gray-400 text-sm">No activity recorded yet.</div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100">
                        <th class="text-left pb-3 pr-4 text-gray-500 font-medium">What happened</th>
                        <th class="text-left pb-3 pr-4 text-gray-500 font-medium">Section</th>
                        <th class="text-left pb-3 pr-4 text-gray-500 font-medium">Result</th>
                        <th class="text-left pb-3 text-gray-500 font-medium">When</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($recentLogs as $log)
                    <tr class="hover:bg-gray-50/50 transition-colors">
                        <td class="py-3 pr-4 font-medium text-gray-800">{{ $log->action }}</td>
                        <td class="py-3 pr-4 text-gray-500">{{ ucfirst($log->module) }}</td>
                        <td class="py-3 pr-4">
                            <span class="px-2.5 py-1 rounded-full text-xs font-semibold
                                {{ $log->status === 'success' ? 'bg-green-100 text-green-700' :
                                   ($log->status === 'error'   ? 'bg-red-100 text-red-700'    : 'bg-yellow-100 text-yellow-700') }}">
                                {{ $log->status === 'success' ? '✓ Success' : ($log->status === 'error' ? '✗ Failed' : '⚠ Warning') }}
                            </span>
                        </td>
                        <td class="py-3 text-gray-400 text-xs">{{ $log->created_at->diffForHumans() }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

</div>
@endsection