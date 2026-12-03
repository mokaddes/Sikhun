<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_sessions', function (Blueprint $table) {
            $table->boolean('is_ai_generated')->default(true)->after('source_type');
            $table->boolean('quota_charged')->default(false)->after('is_ai_generated');
            $table->index(['student_id', 'is_ai_generated'], 'exam_sessions_student_ai_idx');
        });

        DB::table('exam_sessions')
            ->select(['id', 'title', 'config', 'status'])
            ->orderBy('id')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $config = is_string($row->config) ? (json_decode($row->config, true) ?: []) : [];
                    $title = (string) ($row->title ?? '');

                    $isNonAi = ! empty($config['is_mistake_review'])
                        || in_array($config['origin'] ?? null, ['question_bank', 'mistake_review'], true)
                        || array_key_exists('subject_id', $config)
                        || str_starts_with($title, 'কাস্টম মক টেস্ট')
                        || str_starts_with($title, 'ভুল প্রশ্ন রিভিশন টেস্ট');

                    if ($isNonAi) {
                        DB::table('exam_sessions')
                            ->where('id', $row->id)
                            ->update([
                                'is_ai_generated' => false,
                                'quota_charged' => false,
                            ]);
                    } elseif (in_array($row->status, ['in_progress', 'completed'], true)) {
                        DB::table('exam_sessions')
                            ->where('id', $row->id)
                            ->update([
                                'is_ai_generated' => true,
                                'quota_charged' => true,
                            ]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('exam_sessions', function (Blueprint $table) {
            $table->dropIndex('exam_sessions_student_ai_idx');
            $table->dropColumn(['is_ai_generated', 'quota_charged']);
        });
    }
};
