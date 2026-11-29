<?php

use App\Models\StudentApplication;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('student_applications', function (Blueprint $table) {
            // Tələbənin bizdə başladığı kursun (current_course) başlanğıc tarixi:
            // payız qəbulu üçün 1 sentyabr, ara dönəm (yaz) qəbulu üçün 1 mart.
            $table->date('course_start_date')->nullable();
        });

        // Mövcud tələbələr üçün backfill (sertifikatı artıq göndərilənlər):
        // course_start_date, current_course və graduation_year (yeni qayda ilə) yazılır.
        DB::table('student_applications')
            ->leftJoin('applications', 'applications.id', '=', 'student_applications.application_id')
            ->leftJoin('programs', 'programs.id', '=', 'applications.program_id')
            ->leftJoin('degrees', 'degrees.id', '=', 'programs.degree_id')
            ->whereNotNull('student_applications.registered_at')
            ->whereNull('student_applications.course_start_date')
            ->select([
                'student_applications.id',
                'student_applications.registered_at',
                'student_applications.current_course',
                'student_applications.graduation_year',
                'degrees.duration',
            ])
            ->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    $courseStart = StudentApplication::resolveCourseStartDate(Carbon::parse($row->registered_at));
                    $currentCourse = (int) ($row->current_course ?: 1);
                    $duration = (int) ($row->duration ?? 0);

                    DB::table('student_applications')
                        ->where('id', $row->id)
                        ->update([
                            'course_start_date' => $courseStart->toDateString(),
                            'current_course' => $currentCourse,
                            'graduation_year' => $duration > 0
                                ? StudentApplication::calculateGraduationYear($courseStart, $currentCourse, $duration)
                                : $row->graduation_year,
                        ]);
                }
            }, 'student_applications.id', 'id');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('student_applications', function (Blueprint $table) {
            $table->dropColumn('course_start_date');
        });
    }
};
