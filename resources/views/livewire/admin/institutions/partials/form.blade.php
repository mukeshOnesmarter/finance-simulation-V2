<div class="grid gap-6 sm:grid-cols-2">
    <x-admin.form-field label="Name" for="name" :error="$errors->first('name')">
        <input id="name" type="text" wire:model="name" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
    </x-admin.form-field>

    <x-admin.form-field label="Contact email" for="contact_email" :error="$errors->first('contact_email')">
        <input id="contact_email" type="email" wire:model="contact_email" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
    </x-admin.form-field>

    <x-admin.form-field label="Billing contact name" for="billing_contact_name" :error="$errors->first('billing_contact_name')">
        <input id="billing_contact_name" type="text" wire:model="billing_contact_name" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
    </x-admin.form-field>

    <x-admin.form-field label="Timezone" for="timezone" :error="$errors->first('timezone')">
        <input id="timezone" type="text" wire:model="timezone" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
    </x-admin.form-field>

    <x-admin.form-field label="Default currency" for="default_currency" :error="$errors->first('default_currency')">
        <input id="default_currency" type="text" wire:model="default_currency" maxlength="3" class="block w-full rounded-md border-gray-300 shadow-sm uppercase focus:border-indigo-500 focus:ring-indigo-500">
    </x-admin.form-field>

    <div class="flex items-center pt-7">
        <label class="inline-flex items-center gap-3 text-sm font-medium text-gray-700">
            <input type="checkbox" wire:model="active" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
            Active
        </label>
    </div>
</div>

<x-admin.form-field label="Billing address" for="billing_address" :error="$errors->first('billing_address')">
    <textarea id="billing_address" rows="4" wire:model="billing_address" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"></textarea>
</x-admin.form-field>
