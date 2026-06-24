<?php

namespace Database\Seeders;

use App\Models\Institution;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Institutions
        |--------------------------------------------------------------------------
        */

        $institutions = [];

        $institutions[] = Institution::create([
            'name' => 'Demo University',
            'contact_email' => 'admin@demouniversity.edu',
            'billing_address' => 'New Delhi, India',
            'billing_contact_name' => 'Mukesh Kumar',
            'timezone' => 'Asia/Kolkata',
            'default_currency' => 'USD',
            'active' => true,
        ]);

        $institutions[] = Institution::create([
            'name' => 'Delhi School of Business',
            'contact_email' => 'admin@dsb.edu',
            'billing_address' => 'New Delhi, India',
            'billing_contact_name' => 'Finance Department',
            'timezone' => 'Asia/Kolkata',
            'default_currency' => 'USD',
            'active' => true,
        ]);

        $institutions[] = Institution::create([
            'name' => 'Global Management Institute',
            'contact_email' => 'admin@gmi.edu',
            'billing_address' => 'Mumbai, India',
            'billing_contact_name' => 'Accounts Team',
            'timezone' => 'Asia/Kolkata',
            'default_currency' => 'USD',
            'active' => true,
        ]);

        $institutions[] = Institution::create([
            'name' => 'National Commerce College',
            'contact_email' => 'admin@ncc.edu',
            'billing_address' => 'Bangalore, India',
            'billing_contact_name' => 'Registrar Office',
            'timezone' => 'Asia/Kolkata',
            'default_currency' => 'USD',
            'active' => true,
        ]);

        $institutions[] = Institution::create([
            'name' => 'Future Leaders Academy',
            'contact_email' => 'admin@fla.edu',
            'billing_address' => 'Hyderabad, India',
            'billing_contact_name' => 'Academic Office',
            'timezone' => 'Asia/Kolkata',
            'default_currency' => 'USD',
            'active' => true,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Super Admin
        |--------------------------------------------------------------------------
        */

        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'superadmin@flexee.test',
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
        ]);

        $superAdmin->assignRole('super_admin');

        DB::table('user_institutions')->insert([
            'user_id' => $superAdmin->id,
            'institution_id' => $institutions[0]->id,
            'role_at_institution' => 'Super Admin',
            'department' => 'Administration',
            'designation' => 'Platform Owner',
            'joined_at' => now(),
        ]);

        /*
        |--------------------------------------------------------------------------
        | Admin
        |--------------------------------------------------------------------------
        */

        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin@flexee.test',
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
        ]);

        $admin->assignRole('admin');

        DB::table('user_institutions')->insert([
            'user_id' => $admin->id,
            'institution_id' => $institutions[0]->id,
            'role_at_institution' => 'Administrator',
            'department' => 'Administration',
            'designation' => 'Institution Admin',
            'joined_at' => now(),
        ]);

        /*
        |--------------------------------------------------------------------------
        | Faculty
        |--------------------------------------------------------------------------
        */

        $facultyData = [
            [
                'name' => 'Faculty One',
                'email' => 'faculty1@flexee.test',
                'institution' => $institutions[1],
            ],
            [
                'name' => 'Faculty Two',
                'email' => 'faculty2@flexee.test',
                'institution' => $institutions[2],
            ],
            [
                'name' => 'Faculty Three',
                'email' => 'faculty3@flexee.test',
                'institution' => $institutions[3],
            ],
        ];

        foreach ($facultyData as $data) {

            $faculty = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
            ]);

            $faculty->assignRole('faculty');

            DB::table('user_institutions')->insert([
                'user_id' => $faculty->id,
                'institution_id' => $data['institution']->id,
                'role_at_institution' => 'Faculty',
                'department' => 'Finance',
                'designation' => 'Faculty Member',
                'joined_at' => now(),
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Students
        |--------------------------------------------------------------------------
        */

        $studentData = [
            ['Student One', 'student1@flexee.test', $institutions[1]],
            ['Student Two', 'student2@flexee.test', $institutions[2]],
            ['Student Three', 'student3@flexee.test', $institutions[3]],
            ['Student Four', 'student4@flexee.test', $institutions[4]],
            ['Student Five', 'student5@flexee.test', $institutions[4]],
        ];

        foreach ($studentData as $student) {

            $user = User::create([
                'name' => $student[0],
                'email' => $student[1],
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
            ]);

            $user->assignRole('student');

            DB::table('user_institutions')->insert([
                'user_id' => $user->id,
                'institution_id' => $student[2]->id,
                'role_at_institution' => 'Student',
                'department' => 'MBA',
                'designation' => 'Student',
                'joined_at' => now(),
            ]);
        }

        $this->command->info('Demo Data Seeded Successfully.');
    }
}
