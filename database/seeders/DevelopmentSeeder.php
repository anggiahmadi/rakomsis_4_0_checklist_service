<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DevelopmentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('checklists')->insert([
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'form_template_id' => 28, // Replace with an appropriate form template ID for development
                'code' => 'CHK-01', // Replace with an appropriate code for development
                'name' => 'KEBERSIHAN DAN KELENGKAPAN TOILET (08:00 - 10:00)',
                'period' => 'hour',
                'started_time_at' => '08:00:00',
                'ended_time_at' => '09:59:59',
                'mon' => true,
                'tue' => true,
                'wed' => true,
                'thu' => true,
                'fri' => true,
                'sat' => false,
                'sun' => false,
                'need_approval' => false
            ],
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'form_template_id' => 28, // Replace with an appropriate form template ID for development
                'code' => 'CHK-02', // Replace with an appropriate code for development
                'name' => 'KEBERSIHAN DAN KELENGKAPAN TOILET (10:00 - 12:00)',
                'period' => 'hour',
                'started_time_at' => '10:00:00',
                'ended_time_at' => '11:59:59',
                'mon' => true,
                'tue' => true,
                'wed' => true,
                'thu' => true,
                'fri' => true,
                'sat' => false,
                'sun' => false,
                'need_approval' => false,
            ],
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'form_template_id' => 28, // Replace with an appropriate form template ID for development
                'code' => 'CHK-03', // Replace with an appropriate code for development
                'name' => 'KEBERSIHAN DAN KELENGKAPAN TOILET (12:00 - 14:00)',
                'period' => 'hour',
                'started_time_at' => '12:00:00',
                'ended_time_at' => '13:59:59',
                'mon' => true,
                'tue' => true,
                'wed' => true,
                'thu' => true,
                'fri' => true,
                'sat' => false,
                'sun' => false,
                'need_approval' => false,
            ],
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'form_template_id' => 28, // Replace with an appropriate form template ID for development
                'code' => 'CHK-04', // Replace with an appropriate code for development
                'name' => 'KEBERSIHAN DAN KELENGKAPAN TOILET (14:00 - 16:00)',
                'period' => 'hour',
                'started_time_at' => '14:00:00',
                'ended_time_at' => '15:59:59',
                'mon' => true,
                'tue' => true,
                'wed' => true,
                'thu' => true,
                'fri' => true,
                'sat' => false,
                'sun' => false,
                'need_approval' => false,
            ],
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'form_template_id' => 29, // Replace with an appropriate form template ID for development
                'code' => 'CHK-05', // Replace with an appropriate code for development
                'name' => 'PEMAKAIAN LISTRIK HARIAN',
                'period' => 'day',
                'started_time_at' => null,
                'ended_time_at' => null,
                'mon' => true,
                'tue' => true,
                'wed' => true,
                'thu' => true,
                'fri' => true,
                'sat' => true,
                'sun' => true,
                'need_approval' => false,
            ],
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'form_template_id' => 30, // Replace with an appropriate form template ID for development
                'code' => 'CHK-06', // Replace with an appropriate code for development
                'name' => 'PEMERIKSAAN CCTV MINGGUAN',
                'period' => 'week',
                'started_time_at' => null,
                'ended_time_at' => null,
                'mon' => true,
                'tue' => true,
                'wed' => true,
                'thu' => true,
                'fri' => true,
                'sat' => true,
                'sun' => true,
                'need_approval' => true,
            ]
        ]);

        DB::table('checklist_targets')->insert([
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'code' => 'TGT-01',
                'name' => 'Checklist Target 1',
                'started_at' => date('Y-01-01 00:00:00'),
                'ended_at' => date('Y-12-31 23:59:59')
            ]
        ]);

        DB::table('checklist_target_details')->insert([
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'checklist_target_id' => 1, // Replace with an appropriate checklist target ID for development
                'checklist_id' => 1,
                'location_id' => 1, // Replace with an appropriate location ID for development
                'allotment' => 'location',
                'allotment_name' => 'Toilet di Jakarta',
                'timezone' => 'asia/jakarta'
            ],
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'checklist_target_id' => 1, // Replace with an appropriate checklist target ID for development
                'checklist_id' => 1,
                'location_id' => 2, // Replace with an appropriate location ID for development
                'allotment' => 'location',
                'allotment_name' => 'Toilet di Makassar',
                'timezone' => 'asia/makassar'
            ],
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'checklist_target_id' => 1, // Replace with an appropriate checklist target ID for development
                'checklist_id' => 2,
                'location_id' => 1, // Replace with an appropriate location ID for development
                'allotment' => 'location',
                'allotment_name' => 'Toilet di Jakarta',
                'timezone' => 'asia/jakarta'
            ],
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'checklist_target_id' => 1, // Replace with an appropriate checklist target ID for development
                'checklist_id' => 2,
                'location_id' => 2, // Replace with an appropriate location ID for development
                'allotment' => 'location',
                'allotment_name' => 'Toilet di Makassar',
                'timezone' => 'asia/makassar'
            ],
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'checklist_target_id' => 1, // Replace with an appropriate checklist target ID for development
                'checklist_id' => 3,
                'location_id' => 1, // Replace with an appropriate location ID for development
                'allotment' => 'location',
                'allotment_name' => 'Toilet di Jakarta',
                'timezone' => 'asia/jakarta'
            ],
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'checklist_target_id' => 1, // Replace with an appropriate checklist target ID for development
                'checklist_id' => 3,
                'location_id' => 2, // Replace with an appropriate location ID for development
                'allotment' => 'location',
                'allotment_name' => 'Toilet di Makassar',
                'timezone' => 'asia/makassar'
            ],
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'checklist_target_id' => 1, // Replace with an appropriate checklist target ID for development
                'checklist_id' => 4,
                'location_id' => 1, // Replace with an appropriate location ID for development
                'allotment' => 'location',
                'allotment_name' => 'Toilet di Jakarta',
                'timezone' => 'asia/jakarta'
            ],
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'checklist_target_id' => 1, // Replace with an appropriate checklist target ID for development
                'checklist_id' => 4,
                'location_id' => 2, // Replace with an appropriate location ID for development
                'allotment' => 'location',
                'allotment_name' => 'Toilet di Makassar',
                'timezone' => 'asia/makassar'
            ],
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'checklist_target_id' => 1, // Replace with an appropriate checklist target ID for development
                'checklist_id' => 5,
                'location_id' => 1, // Replace with an appropriate location ID for development
                'allotment' => 'location',
                'allotment_name' => 'Pemeriksaan Listrik Harian di Jakarta',
                'timezone' => 'asia/jakarta'
            ],
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'checklist_target_id' => 1, // Replace with an appropriate checklist target ID for development
                'checklist_id' => 5,
                'location_id' => 2, // Replace with an appropriate location ID for development
                'allotment' => 'location',
                'allotment_name' => 'Pemeriksaan Listrik Harian di Makassar',
                'timezone' => 'asia/makassar'
            ],
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'checklist_target_id' => 1, // Replace with an appropriate checklist target ID for development
                'checklist_id' => 6,
                'location_id' => 1, // Replace with an appropriate location ID for development
                'allotment' => 'location',
                'allotment_name' => 'Pemeriksaan CCTV Mingguan di Jakarta',
                'timezone' => 'asia/jakarta'
            ],
            [
                'tenant_id' => 1, // Replace with an appropriate tenant ID for development
                'checklist_target_id' => 1, // Replace with an appropriate checklist target ID for development
                'checklist_id' => 6,
                'location_id' => 2, // Replace with an appropriate location ID for development
                'allotment' => 'location',
                'allotment_name' => 'Pemeriksaan CCTV Mingguan di Makassar',
                'timezone' => 'asia/makassar'
            ]
        ]);
    }
}
