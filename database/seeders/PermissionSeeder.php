<?php

namespace Database\Seeders;

use App\Models\Navigation;
use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Role::create(['name' => 'admin']);
        Role::create(['name' => 'kajur']);
        Role::create(['name' => 'dbs']);
        Role::create(['name' => 'dosen']);
        Role::create(['name' => 'mahasiswa']);
        Role::create(['name' => 'manajer nuir']);
        Role::create(['name' => 'validator nuir']);

        Permission::create(['name' => 'access dashboard kajur'])->assignRole('kajur');
        Permission::create(['name' => 'access dashboard dbs'])->syncRoles(['dbs', 'admin']);
        Permission::create(['name' => 'access dashboard dosen'])->assignRole('dosen');
        Permission::create(['name' => 'access dashboard mahasiswa'])->assignRole('mahasiswa');

        $actions = ['read', 'create', 'update', 'delete'];

        // general permission for ADMIN
        $general_permissions = [
            'roles',
            'users',
            'permissions',
            'navigations',
            'selection stages',
            'selection elements',
            'selection element comments',
            'selection guides',
            'guide allocations',
            'guide groups',
            'exam types',
            'exam form items',
            'exam registrations',
            'examiners',
            'exam scores',
            'stages',
            'elements',
            'element comments',
        ];
        $permissions = [];
        foreach ($general_permissions as $general_permission) {
            foreach ($actions as $action_value) {
                array_push($permissions,$action_value.' '.$general_permission);
            }
        }

        foreach ($permissions as $permission) {
            Permission::create(['name' => $permission])->assignRole('admin');
        }

        // MENU for ADMIN
        $admin_access = [
            ['role','setting/roles'],
            ['permission','setting/permissions'],
            ['user','setting/users'],
            ['navigation','setting/navigations'],
            ['stage','setting/selectionstages'],
            ['element','setting/selectionelements'],
            ['elementcomment','setting/selectionelementcomments'],
            ['guide','setting/selectionguides'],
            ['guideallocation','setting/selectionguideallocations'],
            ['guidegroup','setting/selectionguidegroups'],
            ['exam type','setting/exam/types'],
            ['exam form item','setting/exam/formitems'],
            ['exam registration','setting/examregistrations'],
            ['examiner','setting/examexaminers'],
            ['exam score','setting/examscores'],
        ];

        // Role Admin
        $permissions = [];
        foreach ($admin_access as $access_value) {
                array_push($permissions,'access '.$access_value[1]);
        }
        foreach ($permissions as $permission) {
            Permission::create(['name' => $permission])->assignRole('admin');
        }
        // MENU setting
        $setting = Navigation::create([
            'name' => 'Setting',
            'url' => 'setting',
            'parent_id' => null,
            'order' => 'A00',
        ]);
        foreach ($admin_access as $child) {
            $setting->children()->create([
                'name' => $child[0],
                'url' => $child[1],
                'order' => (Navigation::where('parent_id',$setting->id)->count()+1<10 ? 'A0':'A').Navigation::where('parent_id',$setting->id)->count()+1,
            ]);
        }

        // general permission for MAHASISWA
        // MENU for MAHASISWA
        $mahasiswa_access = [
            ['join tahapan','selection/stages'],
            ['ajuan NUIR','selection/elements'],
            ['ajuan pembimbing','selection/guides'],
            ['registrasi ujian','exam/registrations'],
        ];
        $permissions = [];
        foreach ($mahasiswa_access as $access_value) {
            array_push($permissions,'access '.$access_value[1]);
        }

        foreach ($permissions as $permission) {
            $permissionOne = Permission::create(['name' => $permission]);
            $permissionOne->assignRole('mahasiswa');
        }

        // MENU selection
        $setting = Navigation::create([
            'name' => 'MAHASISWA',
            'url' => 'mahasiswa',
            'parent_id' => null,
            'order' => 'M00',
        ]);
        foreach ($mahasiswa_access as $child) {
            $setting->children()->create([
                'name' => $child[0],
                'url' => $child[1],
                'order' => (Navigation::where('parent_id',$setting->id)->count()+1<10 ? 'M0':'M').Navigation::where('parent_id',$setting->id)->count()+1,
            ]);
        }

        // general permission for DOSEN
        // menu for DOSEN
        $dosen_access = [
            ['ajuan pembimbing','selection/guiderespons'],
            ['penilaian ujian','examination/scoring'],
        ];
        $permissions = [];
        foreach ($dosen_access as $access_value) {
            array_push($permissions,'access '.$access_value[1]);
        }

        foreach ($permissions as $permission) {
            Permission::create(['name' => $permission])->assignRole('dosen');
        }

        // MENU selection
        $setting = Navigation::create([
            'name' => 'DOSEN',
            'url' => 'dosen',
            'parent_id' => null,
            'order' => 'D00',
        ]);
        foreach ($dosen_access as $child) {
            $setting->children()->create([
                'name' => $child[0],
                'url' => $child[1],
                'order' => (Navigation::where('parent_id',$setting->id)->count()+1<10 ? 'D0':'D').Navigation::where('parent_id',$setting->id)->count()+1,
            ]);
        }

        // general permission for DBS
        $dbs_access = [
            ['quota pembimbing','selection/guide/allocations'],
            ['kelompok pembimbing','selection/guide/groups'],
            ['verifikasi NUIR','selection/element/verifications'],
            ['komentar NUIR','selection/element/comments'],
            ['registrasi ujian','exam/registration/lists'],
            ['set penguji','exam/examiners'],
        ];
        $permissions = [];
        foreach ($dbs_access as $access_value) {
            array_push($permissions,'access '.$access_value[1]);
        }

        foreach ($permissions as $permission) {
            $permissionOne = Permission::create(['name' => $permission]);
            $permissionOne->assignRole('dbs');
        }

        // MENU selection
        $setting = Navigation::create([
            'name' => 'DBS',
            'url' => 'dbs',
            'parent_id' => null,
            'order' => 'C00',
        ]);
        foreach ($dbs_access as $child) {
            $setting->children()->create([
                'name' => $child[0],
                'url' => $child[1],
                'order' => (Navigation::where('parent_id',$setting->id)->count()+1<10 ? 'C0':'C').Navigation::where('parent_id',$setting->id)->count()+1,
            ]);
        }
        // khusus dosen
        $permissions = [
            'respon selection guide',
            'decline selection',
            'accept selection',
        ];

        foreach ($permissions as $permission) {
            Permission::create(['name' => $permission])->assignRole('dosen');
        }
        // khusus mahasiswa
        $permissions = [
            'cancel selection',
        ];

        foreach ($permissions as $permission) {
            Permission::create(['name' => $permission])->assignRole('mahasiswa');
        }
        Permission::create(['name' => 'join stage 1']);
        Permission::create(['name' => 'join stage 2']);
        Permission::create(['name' => 'join stage 3']);
        Permission::create(['name' => 'join exam']);
        Permission::create(['name' => 'create exam registration'])->assignRole('mahasiswa');
        Permission::create(['name' => 'force edit score'])->assignRole('admin');
        Permission::create(['name' => 'access exam/schedule-planner'])->assignRole(['admin', 'dbs']);
        Permission::create(['name' => 'manage exam unavailability'])->assignRole('dosen');

        Permission::firstOrCreate(['name' => 'active'])->syncRoles(['admin', 'dbs', 'dosen', 'mahasiswa', 'kajur', 'manajer nuir', 'validator nuir']);

        Permission::create(['name' => 'manage nuir settings'])->assignRole(['dbs', 'manajer nuir']);
        Permission::create(['name' => 'manage nuir guide quota'])->assignRole('manajer nuir');
        Permission::create(['name' => 'access setting/nuir-settings'])->assignRole('dbs');

        $dbsNav = Navigation::where('order', 'C00')->first();
        if ($dbsNav) {
            $dbsNav->children()->create([
                'name' => 'konfigurasi NUIR',
                'url' => 'setting/nuir-settings',
                'order' => 'C0'.($dbsNav->children()->count() + 1),
            ]);
        }

        Permission::create(['name' => 'create nuir submission'])->assignRole('mahasiswa');
        Permission::create(['name' => 'update nuir submission'])->assignRole('mahasiswa');
        Permission::create(['name' => 'read nuir submission'])->assignRole('mahasiswa');
        Permission::create(['name' => 'access nuir/submission'])->assignRole('mahasiswa');

        $mahaNav = Navigation::where('order', 'M00')->first();
        if ($mahaNav) {
            $mahaNav->children()->create([
                'name' => 'pengajuan NUIR',
                'url' => 'nuir/submission',
                'order' => 'M0'.($mahaNav->children()->count() + 1),
            ]);
        }

        Permission::create(['name' => 'review nuir submission'])->assignRole('dbs');
        Permission::where('name', 'read nuir submission')->first()?->assignRole('dbs');
        Permission::create(['name' => 'access setting/nuir/submissions'])->assignRole('dbs');

        $dbsNavReview = Navigation::where('order', 'C00')->first();
        if ($dbsNavReview) {
            $dbsNavReview->children()->create([
                'name' => 'review NUIR',
                'url' => 'setting/nuir/submissions',
                'order' => 'C0'.($dbsNavReview->children()->count() + 1),
            ]);
        }

        Permission::create(['name' => 'create nuir proposal'])->assignRole('mahasiswa');
        Permission::create(['name' => 'read nuir proposal'])->assignRole('mahasiswa');
        Permission::create(['name' => 'access nuir/proposal'])->assignRole('mahasiswa');

        $mahaNavProposal = Navigation::where('order', 'M00')->first();
        if ($mahaNavProposal) {
            $mahaNavProposal->children()->create([
                'name' => 'usulan calon pembimbing NUIR',
                'url' => 'nuir/proposal',
                'order' => 'M0'.($mahaNavProposal->children()->count() + 1),
            ]);
        }

        Permission::create(['name' => 'respond nuir proposal'])->assignRole('dosen');
        Permission::where('name', 'read nuir proposal')->first()?->assignRole('dosen');
        Permission::create(['name' => 'access nuir/dosen'])->assignRole('dosen');

        $dosenNav = Navigation::where('order', 'D00')->first();
        if ($dosenNav) {
            $dosenNav->children()->create([
                'name' => 'usulan NUIR masuk',
                'url' => 'nuir/dosen',
                'order' => 'D0'.($dosenNav->children()->count() + 1),
            ]);
        }

        Permission::create(['name' => 'access dashboard manajer nuir'])->assignRole('manajer nuir');
        Permission::create(['name' => 'access dashboard validator nuir'])->assignRole('validator nuir');
        Permission::create(['name' => 'delegate nuir validator'])->assignRole('manajer nuir');
        Permission::create(['name' => 'delete nuir submission'])->assignRole('manajer nuir');
        Permission::create(['name' => 'validate nuir references'])->assignRole('validator nuir');
        Permission::create(['name' => 'finalize nuir guide'])->assignRole('manajer nuir');
        Permission::create(['name' => 'ratify selection stage'])->assignRole('manajer nuir');
        Permission::where('name', 'read nuir submission')->first()?->assignRole(['manajer nuir', 'validator nuir']);
        $this->call(ThesisCheckPermissionDeltaSeeder::class);
    }
}
