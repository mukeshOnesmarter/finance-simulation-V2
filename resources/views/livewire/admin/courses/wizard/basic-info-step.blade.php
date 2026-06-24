<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Admin / Courses / Wizard</div>
            <h1 class="text-2xl font-semibold text-gray-900">Course setup</h1>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8 space-y-6">
        <livewire:admin.courses.wizard.wizard-progress current-step="create" />

        <x-admin.card>
            <form wire:submit="save" class="space-y-6 p-6">
                <div class="grid gap-6 sm:grid-cols-2">
                    <x-admin.form-field label="Course name" for="name" :error="$errors->first('name')">
                        <input id="name" type="text" wire:model="name" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </x-admin.form-field>

                    <x-admin.form-field label="Institution" for="institution_id" :error="$errors->first('institution_id')">
                        <select id="institution_id" wire:model="institution_id" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="">Select institution</option>
                            @foreach($institutions as $institution)
                                <option value="{{ $institution->id }}">{{ $institution->name }}</option>
                            @endforeach
                        </select>
                    </x-admin.form-field>

                    <x-admin.form-field label="Scenario" for="scenario_id" :error="$errors->first('scenario_id')">
                        <select id="scenario_id" wire:model="scenario_id" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="">Select scenario</option>
                            @foreach($scenarios as $scenario)
                                <option value="{{ $scenario->id }}">{{ $scenario->name }}</option>
                            @endforeach
                        </select>
                    </x-admin.form-field>

                    <x-admin.form-field label="Start date" for="start_date" :error="$errors->first('start_date')">
                        <input id="start_date" type="date" wire:model="start_date" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </x-admin.form-field>

                    <x-admin.form-field label="End date" for="end_date" :error="$errors->first('end_date')">
                        <input id="end_date" type="date" wire:model="end_date" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </x-admin.form-field>

                    <x-admin.form-field label="Number of quarters" for="num_quarters" :error="$errors->first('num_quarters')">
                        <input id="num_quarters" type="number" min="1" wire:model="num_quarters" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </x-admin.form-field>

                    <x-admin.form-field label="Number of firms" for="num_firms" :error="$errors->first('num_firms')">
                        <input id="num_firms" type="number" min="1" wire:model="num_firms" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </x-admin.form-field>

                    <x-admin.form-field label="Days per quarter" for="days_per_quarter" :error="$errors->first('days_per_quarter')">
                        <input id="days_per_quarter" type="number" min="0" wire:model="days_per_quarter" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </x-admin.form-field>

                    <x-admin.form-field label="Max students" for="max_students" :error="$errors->first('max_students')">
                        <input id="max_students" type="number" min="0" wire:model="max_students" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </x-admin.form-field>

                    <x-admin.form-field label="License fee per student USD" for="license_fee_per_student_usd" :error="$errors->first('license_fee_per_student_usd')">
                        <input id="license_fee_per_student_usd" type="number" min="0" step="0.01" wire:model="license_fee_per_student_usd" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </x-admin.form-field>

                    <x-admin.form-field label="Total invoice USD" for="total_invoice_usd" :error="$errors->first('total_invoice_usd')">
                        <input id="total_invoice_usd" type="number" min="0" step="0.01" wire:model="total_invoice_usd" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </x-admin.form-field>

                    <x-admin.form-field label="Payment mode" for="payment_mode" :error="$errors->first('payment_mode')">
                        <input id="payment_mode" type="text" wire:model="payment_mode" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </x-admin.form-field>

                    <x-admin.form-field label="Payment status" for="payment_status" :error="$errors->first('payment_status')">
                        <input id="payment_status" type="text" wire:model="payment_status" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </x-admin.form-field>

                    <div class="space-y-2 pt-7">
                        <label class="flex items-center gap-3 text-sm font-medium text-gray-700">
                            <input type="checkbox" wire:model="ai_analysis_enabled" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
                            AI analysis enabled
                        </label>
                    </div>
                </div>

                <div class="rounded-md bg-blue-50 p-4 text-sm text-blue-900">
                    This step creates the course shell only. Quarters, decisions, faculty assignment, deployment, and firms are configured later.
                </div>

                <div class="flex justify-end gap-3 border-t border-gray-200 pt-6">
                    <x-admin.button variant="secondary" :href="route('admin.courses.index')">Cancel</x-admin.button>
                    <x-admin.button type="submit">Save and continue</x-admin.button>
                </div>
            </form>
        </x-admin.card>
    </div>
</div>
