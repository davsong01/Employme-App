<?php

namespace DavidOghi\CertificateGeneration\Http\Controllers;

use DavidOghi\CertificateGeneration\Contracts\CertificateContext;
use DavidOghi\CertificateGeneration\Contracts\CertificateScope;
use DavidOghi\CertificateGeneration\Models\CertificateTemplate;
use DavidOghi\CertificateGeneration\Services\CertificateManager;
use App\Models\Program;
use App\Models\Certificate;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class CertificateTemplateController extends Controller
{
    public function __construct(
        private CertificateManager $certificates,
        private CertificateContext $context,
        private CertificateScope $scope,
    ) {}

    public function index(Request $request)
    {
        abort_unless($this->context->canManage(), 403);
        $filters = $request->only(['search', 'status', 'module']);
        $query = $this->scope->apply($this->templateQuery());

        $templates = $query
            ->with(['creator', 'programs'])->withCount(['issuedCertificates', 'programs'])
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(
                fn ($query) => $query->where('name', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%")
            ))
            ->when(($filters['status'] ?? '') !== '', fn ($query) => $query->where('status', (bool) $filters['status']))
            ->when($filters['module'] ?? null, fn ($query, $module) => $query->forModule($module))
            ->latest('id')->paginate(15)->withQueryString();

        $templates->getCollection()->transform(function (CertificateTemplate $template): CertificateTemplate {
            $legacyIssuedCount = Certificate::query()
                ->whereIn('program_id', $template->programs->pluck('id'))
                ->count();
            $template->issued_certificates_count += $legacyIssuedCount;
            $description = (string) ($template->description ?? '');
                
            $template->display_description = $description;
            return $template;
        });

        $model = config('certificates.models.template', CertificateTemplate::class);

        return view('certificates::templates.index', [
            'templates' => $templates,
            'filters' => $filters,
            'modules' => $this->certificates->supportedModules(),
            'summary' => [
                'total' => $this->scope->apply($model::query())->count(),
                'active' => $this->scope->apply($model::query())->active()->count(),
                'issued' => $this->scope->apply(config('certificates.models.issued_certificate')::query())->count()
                    + Certificate::query()->whereIn('program_id', Program::whereNotNull('certificate_template_id')->select('id'))->count(),
                'assigned_programs' => Program::whereNotNull('certificate_template_id')->count(),
            ],
        ]);
    }

    public function create()
    {
        abort_unless($this->context->canManage(), 403);

        return view('certificates::templates.edit', $this->formData());
    }

    public function store(Request $request)
    {
        abort_unless($this->context->canManage(), 403);
        $validated = $this->validated($request);
        $template = $this->certificates->create($validated, $this->context->actor());
        $this->syncPrograms($template, $request);

        return redirect()->route($this->routeName('manage.templates.edit'), $template)
            ->with('success', 'Certificate template created successfully.');
    }

    public function show(string|int $template)
    {
        $template = $this->resolveTemplate($template);
        abort_unless($this->context->canManage(), 403);
        abort_unless($this->scope->owns($template, $this->context->actor()), 404);

        return view('certificates::templates.show', array_merge($this->formData($template), compact('template')));
    }

    public function edit(string|int $template)
    {
        $template = $this->resolveTemplate($template);
        abort_unless($this->context->canManage(), 403);
        abort_unless($this->scope->owns($template, $this->context->actor()), 404);

        return view('certificates::templates.edit', array_merge($this->formData($template), compact('template')));
    }

    public function update(Request $request, string|int $template)
    {
        $template = $this->resolveTemplate($template);
        
        abort_unless($this->context->canManage(), 403);
        $validated = $this->validated($request, false);
        $template = $this->certificates->update($template, $validated, $this->context->actor());
        $this->syncPrograms($template, $request);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Certificate template saved successfully.',
                'template_id' => $template->id,
            ]);
        }

        return redirect()->route($this->routeName('manage.templates.edit'), $template)
            ->with('success', 'Certificate template updated successfully.');
    }

    public function destroy(string|int $template)
    {
        $template = $this->resolveTemplate($template);
        abort_unless($this->context->canManage(), 403);
        $this->certificates->delete($template, $this->context->actor());

        return redirect()->route($this->routeName('manage.templates.index'))
            ->with('success', 'Certificate template deleted successfully.');
    }

    public function duplicate(string|int $template)
    {
        $template = $this->resolveTemplate($template);
        abort_unless($this->context->canManage(), 403);
        $copy = $this->certificates->duplicate($template, $this->context->actor());

        return redirect()->route($this->routeName('manage.templates.edit'), $copy)
            ->with('success', 'Certificate template duplicated successfully.');
    }

    public function download(string|int $template)
    {
        $template = $this->resolveTemplate($template);
        abort_unless($this->context->canManage(), 403);
        abort_unless($this->scope->owns($template, $this->context->actor()), 404);
        abort_unless($template->certificate_template && Storage::disk(config('certificates.storage.disk'))->exists($template->certificate_template), 404);

        $disk = Storage::disk(config('certificates.storage.disk'));
        $absolute = $disk->path($template->certificate_template);
        $name = basename($template->certificate_template);

        return response()->download($absolute, $name);
    }

    public function preview(Request $request, string|int|null $template = null)
    {
        $template = $template === null ? null : $this->resolveTemplate($template);
        abort_unless($this->context->canManage(), 403);
        if ($template) {
            abort_unless($this->scope->owns($template, $this->context->actor()), 404);
        }
        $data = $this->validated($request, false);
        if ($template) {
            $sample = $this->randomParticipantData($template);
            $data = array_replace($data, $sample);
        }
        $preview = $this->certificates->preview($data, $template);
        $absolute = Storage::disk(config('certificates.storage.disk'))->path($preview['relative_path']);
        $mime = mime_content_type($absolute) ?: 'image/png';

        return response()->json([
            'preview_url' => $preview['preview_url'],
            'preview_data_url' => 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($absolute)),
            'message' => 'Preview generated successfully.',
        ]);
    }

    private function randomParticipantData(CertificateTemplate $template): array
    {
        $program = Program::query()
            ->where('certificate_template_id', $template->id)
            ->whereHas('users')
            ->inRandomOrder()
            ->first();

        if (! $program) {
            $program = Program::query()
                ->where('id', '<>', 1)
                ->whereHas('users')
                ->inRandomOrder()
                ->first();
        }

        if (! $program) {
            return [];
        }

        $participant = $program->users()->inRandomOrder()->first();
        if (! $participant) {
            return [];
        }

        return [
            'name' => $this->context->recipientName($participant),
            'email' => $this->context->recipientEmail($participant),
            'program_name' => $program->p_name,
            'course_name' => $program->p_name,
            'date_issued' => now()->format(config('certificates.rendering.issued_date_format', 'jS \\d\\a\\y \\o\\f F, Y')),
        ];
    }

    private function validated(Request $request, bool $backgroundRequired = true): array
    {
        $modules = $this->certificates->supportedModules();
        $mimes = implode(',', config('certificates.uploads.mimes', ['jpg', 'jpeg', 'png', 'webp']));
        $maxKilobytes = max(1, (int) config('certificates.uploads.max_kb', 10240));
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['nullable', 'boolean'],
            'program_ids' => ['nullable', 'array'],
            'program_ids.*' => ['nullable', 'integer', Rule::exists(config('certificates.models.program', Program::class), 'id')],
            'program_statuses' => ['nullable', 'array'],
            'program_statuses.*' => ['nullable', 'string', Rule::in(['draft', 'published'])],
            'supported_modules' => $modules === [] ? ['prohibited'] : ['nullable', 'array'],
            'supported_modules.*' => ['string', Rule::in(array_keys($modules))],
            'settings' => ['nullable'],
            'preview_key' => ['nullable', 'string', 'max:100'],
            'certificate_template_upload' => [$backgroundRequired ? 'required' : 'nullable', 'file', 'mimes:'.$mimes, 'max:'.$maxKilobytes],
        ]);

        $data['status'] = $request->boolean('status');

        return $data;
    }

    private function formData(?CertificateTemplate $template = null): array
    {
        $background = null;
        if ($template?->certificate_template) {
            $disk = Storage::disk(config('certificates.storage.disk'));
            if ($disk->exists($template->certificate_template)) {
                $absolute = $disk->path($template->certificate_template);
                $background = 'data:'.(mime_content_type($absolute) ?: 'image/png').';base64,'.base64_encode((string) file_get_contents($absolute));
            }
        }

        $programsQuery = Program::where('id', '<>', 1)
            ->orderBy('p_name');

        if ($template) {
            $programsQuery->where(function ($query) use ($template): void {
                $query->whereNull('certificate_template_id')
                    ->orWhere('certificate_template_id', $template->id);
            });
        } else {
            $programsQuery->whereNull('certificate_template_id');
        }

        $programs = $programsQuery->get()->values();

        return [
            'modules' => $this->certificates->supportedModules(),
            'fontOptions' => $this->certificates->certificateFontType(),
            'backgroundPreview' => $background,
            'previewKey' => $template ? 'template-'.$template->id : 'draft-'.str()->uuid(),
            'programs' => $programs,
            'selectedProgramRows' => $template
                ? Program::where('certificate_template_id', $template->id)
                    ->orderBy('p_name')
                    ->get()
                    ->map(function (Program $program): array {
                        $settings = is_array($program->auto_certificate_settings) ? $program->auto_certificate_settings : [];

                        return [
                            'program_id' => $program->id,
                            'status' => data_get($settings, 'auto_certificate_status') === 'yes' ? 'published' : 'draft',
                        ];
                    })
                    ->values()
                    ->all()
                : [],
            'selectedProgramIds' => $template
                ? Program::where('certificate_template_id', $template->id)->pluck('id')->all()
                : [],
        ];
    }

    private function syncPrograms(CertificateTemplate $template, Request $request): void
    {
        $programIds = $request->input('program_ids', []);
        $programStatuses = $request->input('program_statuses', []);

        if (! is_array($programIds)) {
            $programIds = [];
        }

        if (! is_array($programStatuses)) {
            $programStatuses = [];
        }

        $assignments = [];

        foreach ($programIds as $index => $programId) {
            $programId = (int) $programId;

            if ($programId <= 0) {
                continue;
            }

            $assignments[$programId] = [
                'program_id' => $programId,
                'auto_certificate_status' => $programStatuses[$index] ?? null,
            ];
        }

        $programIds = array_keys($assignments);

        Program::where('certificate_template_id', $template->id)
            ->when($programIds !== [], fn ($query) => $query->whereNotIn('id', $programIds))
            ->update(['certificate_template_id' => null]);

        if ($assignments !== []) {
            Program::whereIn('id', $programIds)
                ->get()
                ->each(function (Program $program) use ($template, $assignments): void {
                    $assignment = $assignments[$program->id] ?? null;

                    if ($assignment === null) {
                        return;
                    }

                    $settings = is_array($program->auto_certificate_settings) ? $program->auto_certificate_settings : [];
                    $settings['auto_certificate_status'] = $assignment['auto_certificate_status'] == 'published' ? 'yes' : 'no';
                        
                    $program->update([
                        'certificate_template_id' => $template->id,
                        'auto_certificate_settings' => $settings,
                    ]);
                });
        }
    }

    private function templateQuery()
    {
        $model = config('certificates.models.template', CertificateTemplate::class);

        return $model::query();
    }

    private function resolveTemplate(string|int $value): CertificateTemplate
    {
        $model = config('certificates.models.template', CertificateTemplate::class);
        $instance = new $model;
        $template = $model::query()
            ->where($instance->getRouteKeyName(), $value)
            ->firstOrFail();

        abort_unless($template instanceof CertificateTemplate, 500, 'The configured certificate template model must extend the package model.');

        return $template;
    }

    private function routeName(string $suffix): string
    {
        return config('certificates.routes.name', 'certificates.').$suffix;
    }
}
