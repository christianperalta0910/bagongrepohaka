@extends('layouts.app')

@section('title', 'Settings')
@section('page-title', 'System Settings')
@section('page-subtitle', 'Configure your academic year and system preferences')

@section('content')
<div class="p-8">
    <form method="POST" action="{{ route('settings.update') }}">
        @csrf
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

            {{-- Academic Year --}}
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
                <div class="flex items-center gap-3 mb-6">
                    <div class="bg-primary-50 p-2.5 rounded-xl">
                        <i data-lucide="calendar" class="w-5 h-5 text-primary-500"></i>
                    </div>
                    <div>
                        <h3 class="font-semibold text-gray-900">Academic Year Settings</h3>
                        <p class="text-xs text-gray-400 mt-0.5">Set the current school year and semester</p>
                    </div>
                </div>
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">School Year</label>
                        <p class="text-xs text-gray-400 mb-1.5">Example: 2025-2026</p>
                        <input type="text" name="academic_year"
                               value="{{ $settings['academic_year']->value ?? '2025-2026' }}"
                               class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-primary-300 outline-none bg-gray-50">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Current Semester</label>
                        <p class="text-xs text-gray-400 mb-1.5">Which semester is currently running?</p>
                        <select name="semester"
                                class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-primary-300 outline-none bg-gray-50">
                            @foreach(['First Semester', 'Second Semester', 'Summer'] as $sem)
                            <option value="{{ $sem }}" {{ ($settings['semester']->value ?? '') === $sem ? 'selected' : '' }}>
                                {{ $sem }}
                            </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Maximum Teaching Units per Professor</label>
                        <p class="text-xs text-gray-400 mb-1.5">How many units can a professor handle per semester? (usually 21)</p>
                        <input type="number" name="max_teaching_units"
                               value="{{ $settings['max_teaching_units']->value ?? 21 }}"
                               min="1" max="40"
                               class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-primary-300 outline-none bg-gray-50">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Overload Limit (units)</label>
                        <p class="text-xs text-gray-400 mb-1.5">If a professor goes beyond this number, the system will flag it as overload</p>
                        <input type="number" name="overload_threshold"
                               value="{{ $settings['overload_threshold']->value ?? 25 }}"
                               min="1" max="40"
                               class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-primary-300 outline-none bg-gray-50">
                    </div>
                </div>
            </div>



            {{-- Notification Settings --}}
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
                <div class="flex items-center gap-3 mb-6">
                    <div class="bg-yellow-50 p-2.5 rounded-xl">
                        <i data-lucide="bell" class="w-5 h-5 text-yellow-500"></i>
                    </div>
                    <div>
                        <h3 class="font-semibold text-gray-900">Alert Settings</h3>
                        <p class="text-xs text-gray-400 mt-0.5">Choose what kinds of issues the system should warn you about</p>
                    </div>
                </div>
                <div class="space-y-4">
                    @foreach([
                        ['key' => 'notify_overload',  'label' => 'Warn me if a professor is overloaded',    'desc' => 'The system will flag it if a professor is assigned more units than allowed'],
                        ['key' => 'notify_conflicts', 'label' => 'Warn me about scheduling conflicts',      'desc' => 'The system will alert you if two subjects are assigned to the same professor at the same time'],
                    ] as $notif)
                    <div class="flex items-center justify-between p-4 bg-gray-50 rounded-xl border border-gray-100">
                        <div class="flex-1 mr-4">
                            <div class="text-sm font-semibold text-gray-800">{{ $notif['label'] }}</div>
                            <div class="text-xs text-gray-400 mt-0.5">{{ $notif['desc'] }}</div>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer flex-shrink-0">
                            <input type="checkbox" name="{{ $notif['key'] }}" value="1"
                                   {{ ($settings[$notif['key']]->value ?? '1') == '1' ? 'checked' : '' }}
                                   class="sr-only peer">
                            <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none rounded-full peer
                                        peer-checked:after:translate-x-full peer-checked:after:border-white
                                        after:content-[''] after:absolute after:top-[2px] after:left-[2px]
                                        after:bg-white after:border-gray-300 after:border after:rounded-full
                                        after:h-5 after:w-5 after:transition-all peer-checked:bg-primary-500"></div>
                        </label>
                    </div>
                    @endforeach
                </div>
            </div>

            {{-- System Info --}}
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
                <div class="flex items-center gap-3 mb-6">
                    <div class="bg-green-50 p-2.5 rounded-xl">
                        <i data-lucide="shield-check" class="w-5 h-5 text-green-500"></i>
                    </div>
                    <div>
                        <h3 class="font-semibold text-gray-900">System Status</h3>
                        <p class="text-xs text-gray-400 mt-0.5">Current status of the SmartLoad system</p>
                    </div>
                </div>
                <div class="space-y-3">
                    <div class="flex items-center justify-between p-4 bg-gray-50 rounded-xl">
                        <span class="text-sm text-gray-700">SmartLoad Version</span>
                        <span class="text-sm font-semibold text-gray-900">v1.0</span>
                    </div>
                    <div class="flex items-center justify-between p-4 bg-gray-50 rounded-xl">
                        <span class="text-sm text-gray-700">School</span>
                        <span class="text-sm font-semibold text-gray-900">Global Reciprocal College</span>
                    </div>
                    <div class="flex items-center justify-between p-4 bg-gray-50 rounded-xl">
                        <span class="text-sm text-gray-700">Assignment Engine</span>
                        <span class="text-sm font-semibold text-green-600 flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-green-500 animate-pulse"></span> Active & Ready
                        </span>
                    </div>
                    <div class="flex items-center justify-between p-4 bg-gray-50 rounded-xl">
                        <span class="text-sm text-gray-700">Data Storage</span>
                        <span class="text-sm font-semibold text-green-600 flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-green-500 animate-pulse"></span> Connected & Saved
                        </span>
                    </div>
                    <div class="p-4 bg-primary-50 border border-primary-100 rounded-xl">
                        <p class="text-xs text-primary-700 text-center font-medium">
                            💡 SmartLoad is ready to generate your faculty schedule. Go to <strong>AI Assignment</strong> to get started.
                        </p>
                    </div>
                </div>
            </div>

        </div>

        <div class="flex justify-end gap-3 mt-6">
            <a href="{{ route('dashboard') }}"
               class="px-6 py-2.5 border border-gray-200 rounded-xl text-sm font-medium text-gray-600 hover:bg-gray-50 transition-colors">
                Cancel
            </a>
            <button type="submit"
                    class="px-6 py-2.5 bg-primary-500 hover:bg-primary-600 text-white rounded-xl text-sm font-semibold transition-colors flex items-center gap-2">
                <i data-lucide="save" class="w-4 h-4"></i> Save Settings
            </button>
        </div>
    </form>
</div>
@endsection