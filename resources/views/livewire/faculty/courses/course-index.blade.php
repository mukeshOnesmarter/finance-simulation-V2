<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Faculty / My Courses</div>
            <h1 class="text-2xl font-semibold text-gray-900">My Courses</h1>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8 space-y-6">
        <x-admin.card>
            <div class="grid gap-4 p-5 md:grid-cols-3">
                <x-admin.form-field label="State" for="stateFilter">
                    <select id="stateFilter" wire:model.live="stateFilter" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="all">All states</option>
                        @foreach($states as $state)
                            <option value="{{ $state->value }}">{{ $state->value }}</option>
                        @endforeach
                    </select>
                </x-admin.form-field>

                <x-admin.form-field label="Faculty role" for="roleFilter">
                    <select id="roleFilter" wire:model.live="roleFilter" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="all">All roles</option>
                        <option value="primary">Primary</option>
                        <option value="co">Co</option>
                    </select>
                </x-admin.form-field>

                <x-admin.form-field label="Search" for="search">
                    <input id="search" type="search" wire:model.live.debounce.300ms="search" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" placeholder="Course, institution, or scenario">
                </x-admin.form-field>
            </div>
        </x-admin.card>

        <x-admin.card>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <button type="button" wire:click="sortBy('name')" class="font-semibold">Name</button>
                            </th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <button type="button" wire:click="sortBy('institution')" class="font-semibold">Institution</button>
                            </th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <button type="button" wire:click="sortBy('scenario')" class="font-semibold">Scenario</button>
                            </th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <button type="button" wire:click="sortBy('state')" class="font-semibold">State</button>
                            </th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Firms</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Quarters</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Role</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <button type="button" wire:click="sortBy('deployed_to_faculty_at')" class="font-semibold">Deployed</button>
                            </th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Next Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 bg-white">
                        @forelse($courses as $course)
                            @php($action = $actionResolver->resolve($course->state, ['course' => $course->id]))
                            <tr wire:key="faculty-course-{{ $course->id }}">
                                <td class="px-4 py-4 text-sm font-semibold"><a href="{{ route('faculty.courses.show', $course) }}" class="text-indigo-700 hover:text-indigo-900">{{ $course->name }}</a></td>
                                <td class="px-4 py-4 text-sm text-gray-700">{{ $course->institution?->name ?? 'No institution' }}</td>
                                <td class="px-4 py-4 text-sm text-gray-700">{{ $course->scenario?->name ?? 'No scenario' }}</td>
                                <td class="px-4 py-4 text-sm text-gray-700"><x-admin.role-badge :role="$course->state->value" /></td>
                                <td class="px-4 py-4 text-sm text-gray-700">{{ $course->num_firms }}</td>
                                <td class="px-4 py-4 text-sm text-gray-700">{{ $course->num_quarters }}</td>
                                <td class="px-4 py-4 text-sm text-gray-700"><x-admin.role-badge :role="$course->faculty_role" /></td>
                                <td class="px-4 py-4 text-sm text-gray-700">{{ $course->deployed_to_faculty_at?->format('Y-m-d') ?? 'Not deployed' }}</td>
                                <td class="px-4 py-4 text-sm text-gray-700">
                                    @if($action->routeName)
                                        <a href="{{ route($action->routeName, $action->routeParameters ?? []) }}" class="font-semibold text-indigo-700 hover:text-indigo-900">{{ $action->label }}</a>
                                    @else
                                        <span class="font-semibold text-gray-700">{{ $action->label }}</span>
                                        @if($action->isActionable)
                                            <span class="ml-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Coming soon</span>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-4 py-10 text-center text-sm text-gray-500">No assigned courses match these filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="border-t border-gray-200 px-5 py-4">
                {{ $courses->links() }}
            </div>
        </x-admin.card>
    </div>
</div>

