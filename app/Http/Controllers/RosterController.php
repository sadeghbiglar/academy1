<?php

namespace App\Http\Controllers;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Services\CourseRoster;
use App\Services\ExportService;
use App\Services\PdfGenerator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/** خروجی CSV، چاپ و PDF روستر دوره (شماره 93). */
class RosterController extends Controller
{
    public function __construct(private readonly CourseRoster $roster) {}

    public function csv(Request $request, Course $course, ExportService $exports): BinaryFileResponse
    {
        $this->authorizeRoster($course);

        [$status, $search] = $this->filters($request);
        $rows = $this->roster->exportRows($course, $status, $search);
        $name = 'roster-'.$course->id.'-'.jalali_date(now(), 'Ymd');
        $path = $exports->csv($name, CourseRoster::HEADERS, $rows);

        return response()->download($path, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function print(Request $request, Course $course): View
    {
        $this->authorizeRoster($course);

        [$status, $search] = $this->filters($request);
        $course->load('subject', 'teacher');

        return view('courses.print.roster', [
            'course' => $course,
            'rows' => $this->roster->rows($course, $status, $search),
            'status' => $status,
            'search' => $search,
        ]);
    }

    public function pdf(Request $request, Course $course, PdfGenerator $pdf): Response
    {
        $this->authorizeRoster($course);

        [$status, $search] = $this->filters($request);
        $course->load('subject', 'teacher');
        $rows = $this->roster->rows($course, $status, $search);

        return $pdf->download('courses.print.roster', [
            'course' => $course,
            'rows' => $rows,
            'status' => $status,
            'search' => $search,
        ], 'roster-'.$course->id.'.pdf');
    }

    /** @return array{0: string, 1: ?string} */
    private function filters(Request $request): array
    {
        $status = (string) $request->query('status', 'confirmed');

        if ($status !== 'all' && ! in_array($status, array_column(EnrollmentStatus::cases(), 'value'), true)) {
            $status = 'confirmed';
        }

        return [$status, $request->query('search')];
    }

    private function authorizeRoster(Course $course): void
    {
        $this->roster->authorize(auth()->user(), $course);
    }
}
