<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Admin / Users / Create</div>
            <h1 class="text-2xl font-semibold text-gray-900">Create user</h1>
        </div>
    </x-slot>

    <div class="max-w-4xl mx-auto py-8 px-4 sm:px-6 lg:px-8">
        <x-admin.card>
            <form wire:submit="save" class="space-y-6 p-6">
                <div class="grid gap-6 sm:grid-cols-2">
                    <x-admin.form-field label="Name" for="name" :error="$errors->first('name')">
                        <input id="name" type="text" wire:model="name" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </x-admin.form-field>

                    <x-admin.form-field label="Email" for="email" :error="$errors->first('email')">
                        <input id="email" type="email" wire:model="email" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </x-admin.form-field>

                    <x-admin.form-field label="Role" for="role" :error="$errors->first('role')">
                        <select id="role" wire:model="role" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            @foreach($roleOptions as $roleOption)
                                <option value="{{ $roleOption->value }}">{{ $roleOption->value }}</option>
                            @endforeach
                        </select>
                    </x-admin.form-field>

                    <div class="space-y-4 pt-7">
                        <label class="flex items-center gap-3 text-sm font-medium text-gray-700">
                            <input type="checkbox" wire:model="active" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
                            Active
                        </label>
                        <label class="flex items-center gap-3 text-sm font-medium text-gray-700">
                            <input type="checkbox" wire:model="send_invite_email" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
                            Send invite email
                        </label>
                    </div>
                </div>

                <div class="rounded-md bg-amber-50 p-4 text-sm text-amber-900">
                    Invitation email delivery and account setup will be added in a later phase.
                </div>

                <div class="flex justify-end gap-3 border-t border-gray-200 pt-6">
                    <x-admin.button variant="secondary" :href="route('admin.users.index')">Cancel</x-admin.button>
                    <x-admin.button type="submit">Create user</x-admin.button>
                </div>
            </form>
        </x-admin.card>
    </div>
</div>

