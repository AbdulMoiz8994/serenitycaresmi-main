<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Employee;
use App\Services\FormEsignService;
use App\Services\Forms\FormPrefillService;
use App\Services\PacketEsignService;
use App\Support\FormsLibrary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Forms & Signatures on the client / caregiver Documents tab.
 *  - data():  the chart's prefill values + packet list (JSON, staff only)
 *  - blank(): streams a blank fillable PDF from the forms library
 *  - esign(): send selected packet forms for Valora/DocuSign e-signature
 * Filling, packet merge and signed-packet splitting happen in the browser (pdf-lib), and
 * signed files are saved through the normal documents.store upload so naming, folders and
 * the required-documents checklist all behave exactly like a manual upload.
 */
class FormsLibraryController extends Controller
{
    public function __construct(
        private FormPrefillService $prefill,
        private PacketEsignService $packetEsign,
        private FormEsignService $esign,
    ) {}

    public function data(Request $request, string $type, int $id)
    {
        if ($type === 'client') {
            $subject = Client::with(['documents', 'contacts', 'coverageType'])->findOrFail($id);
            $forms = FormsLibrary::forClient($subject);
            $data = $this->prefill->forClient($subject);
        } elseif ($type === 'caregiver') {
            $subject = Employee::with('documents')->findOrFail($id);
            $forms = FormsLibrary::forCaregiver($subject);
            $data = $this->prefill->forCaregiver($subject);
        } else {
            abort(404);
        }

        return response()->json([
            'ok' => true,
            'forms' => $forms,
            'data' => $data,
            'agency_signature' => $this->prefill->agencySignature(),
        ])->header('Cache-Control', 'no-store');
    }

    /** Blank forms page — every form in the library, empty, to print or download. */
    public function index()
    {
        // Sep 28 2026: blank forms now live on the Forms tab (Blank / For a client / For a caregiver).
        return redirect()->route('forms');

        $forms = array_map(function ($f) {
            $f['available'] = FormsLibrary::path($f['code']) !== null;

            return $f;
        }, FormsLibrary::all());

        return view('pages.forms-library.index', [
            'title' => 'Blank Forms',
            'clientForms' => array_values(array_filter($forms, fn ($f) => $f['subject'] === 'client')),
            'caregiverForms' => array_values(array_filter($forms, fn ($f) => $f['subject'] === 'caregiver')),
        ]);
    }

    /** Blank printable copy of an in-app template (e.g. Incident Report) on the SSHC letterhead. */
    public function templateBlank(int $template)
    {
        $tpl = \App\Models\FormTemplate::findOrFail($template);
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pages.forms.pdf', [
            'submission' => null,
            'template' => $tpl,
            'fields' => $tpl->fields ?? [],
            'subjectName' => '',
            'values' => [],
        ])->setPaper('letter');

        return $pdf->stream(\Illuminate\Support\Str::slug($tpl->name).' (blank).pdf');
    }

    public function blank(Request $request, string $code)
    {
        $path = FormsLibrary::path($code);
        abort_unless($path, 404, 'This form is not in the library yet.');
        $form = FormsLibrary::find($code);
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$form['code'].' (blank).pdf"',
            'Cache-Control' => 'private, max-age=600',
        ]);
    }

    public function esign(Request $request, string $type, int $id): JsonResponse
    {
        $validated = $request->validate([
            'codes' => ['required', 'array', 'min:1'],
            'codes.*' => ['required', 'string', 'max:64'],
            'provider' => ['nullable', 'string', Rule::in(FormEsignService::PROVIDERS)],
            'esign_email_choice' => ['nullable', 'in:primary,secondary'],
            'esign_primary_email' => ['nullable', 'email', 'max:255'],
            'esign_secondary_email' => ['nullable', 'email', 'max:255'],
            'esign_also_primary' => ['nullable', 'boolean'],
        ]);

        $orgId = $this->organizationId();
        $subject = $type === 'caregiver'
            ? Employee::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->findOrFail($id)
            : Client::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->findOrFail($id);

        try {
            $recipients = $this->resolveRecipients($request, $subject);
            $result = $this->packetEsign->send(
                $orgId ?? (int) $subject->organization_id,
                $type,
                $id,
                $validated['codes'],
                $request->user(),
                $validated['provider'] ?? FormEsignService::PROVIDER_AUTO,
                $recipients,
            );
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'message' => $result['sent'] === 1
                ? '1 form sent for e-signature.'
                : $result['sent'].' forms sent for e-signature.',
            ...$result,
        ]);
    }

    /**
     * @return list<string>
     */
    private function resolveRecipients(Request $request, Client|Employee $subject): array
    {
        $choice = $request->input('esign_email_choice', 'primary');
        $enteredPrimary = trim((string) $request->input('esign_primary_email', ''));
        $secondary = trim((string) $request->input('esign_secondary_email', ''));
        $alsoPrimary = $request->boolean('esign_also_primary');

        $primary = $this->esign->subjectEmail($subject);
        if (! $primary && $enteredPrimary !== '' && filter_var($enteredPrimary, FILTER_VALIDATE_EMAIL)) {
            $subject->forceFill(['email' => strtolower($enteredPrimary)])->save();
            $primary = strtolower($enteredPrimary);
        }

        $emails = [];
        if ($choice === 'secondary') {
            if ($secondary === '' || ! filter_var($secondary, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages([
                    'esign_secondary_email' => 'Enter a valid secondary email address.',
                ]);
            }
            $emails[] = $secondary;
            if ($alsoPrimary && $primary) {
                $emails[] = $primary;
            }
        } else {
            if (! $primary) {
                throw ValidationException::withMessages([
                    'esign_primary_email' => 'Enter a primary email address (or choose secondary).',
                ]);
            }
            $emails[] = $primary;
        }

        return $this->esign->normalizeEmails($emails);
    }

    private function organizationId(): ?int
    {
        $user = auth()->user();

        return $user?->isSuperAdmin() ? null : $user?->organization_id;
    }
}
