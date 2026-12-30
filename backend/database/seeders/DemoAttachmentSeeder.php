<?php

namespace Database\Seeders;

use App\Models\LeaveRequest;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Seeded Medical leave names "medical-slip-demo.pdf" but had no stored file, so downloading it
 * returned 404. This stores a one-page synthetic PDF for each, on the private disk like a real
 * upload. Idempotent: only rows without a stored path are touched.
 */
class DemoAttachmentSeeder extends Seeder
{
    public const NAME = 'medical-slip-demo.pdf';

    public function run(): void
    {
        if (app()->environment('production')) {
            return;
        }

        LeaveRequest::query()->where('attachment_name', self::NAME)->whereNull('attachment_path')
            ->whereHas('user', fn ($q) => $q->where('email', 'like', '%@example.com'))
            ->each(function (LeaveRequest $leave) {
                $path = "leave-attachments/{$leave->id}/".self::NAME;
                Storage::disk('local')->put($path, self::pdf($leave->id));
                $leave->forceFill(['attachment_path' => $path])->saveQuietly();
            });
    }

    /** A minimal valid PDF that says it is synthetic demo data. */
    public static function pdf(int $leaveId): string
    {
        $text = "Synthetic medical slip (demo data) for leave request #{$leaveId}. Not a real document.";
        $stream = "BT /F1 12 Tf 60 760 Td ({$text}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer'."\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
