<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Admin / Users</div>
                <h1 class="text-2xl font-semibold text-gray-900">Users</h1>
            </div>
            <x-admin.button :href="route('admin.users.create')">Create user</x-admin.button>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8 space-y-6">
        <x-admin.card>
            <div class="grid gap-4 p-4 lg:grid-cols-[1fr_180px_180px]">
                <div>
                    <label for="user-search" class="block text-sm font-medium text-gray-700">Search</label>
                    <input id="user-search" type="search" wire:model.live.debounce.300ms="search" class="mt-2 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" placeholder="Search by name or email">
                </div>
                <div>
                    <label for="role-filter" class="block text-sm font-medium text-gray-700">Role</label>
                    <select id="role-filter" wire:model.live="roleFilter" class="mt-2 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="all">All roles</option>
                        @foreach($roleOptions as $roleOption)
                            <option value="{{ $roleOption->value }}">{{ $roleOption->value }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="active-filter" class="block text-sm font-medium text-gray-700">Verified Status</label>
                    <select id="active-filter" wire:model.live="activeFilter" class="mt-2 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="all">All</option>
                        <option value="active">Verified</option>
                        <option value="inactive">Unverified</option>
                    </select>
                </div>
            </div>
        </x-admin.card>

        <x-admin.card>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500"><button type="button" wire:click="sortBy('name')">Name</button></th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500"><button type="button" wire:click="sortBy('email')">Email</button></th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Roles</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Verified Status</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Email verified</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500"><button type="button" wire:click="sortBy('created_at')">Created</button></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        @forelse($users as $user)
                            <tr wire:key="user-{{ $user->id }}">
                                <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">{{ $user->name }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $user->email }}</td>
                                <td class="px-6 py-4 text-sm text-gray-700">
                                    <div class="flex flex-wrap gap-2">
                                        @forelse($user->roles as $role)
                                            <x-admin.role-badge :role="$role->name" />
                                        @empty
                                            <span class="text-gray-500">No role</span>
                                        @endforelse
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm"><x-admin.status-badge :active="$user->email_verified_at !== null" /></td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">{{ $user->email_verified_at?->format('Y-m-d') ?? 'Not verified' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">{{ $user->created_at?->format('Y-m-d') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-8 text-center text-sm text-gray-500">No users found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="border-t border-gray-200 px-6 py-4">
                {{ $users->links() }}
            </div>
        </x-admin.card>
    </div>
</div>

