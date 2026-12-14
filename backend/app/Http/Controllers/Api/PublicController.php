<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

class PublicController
{
    public function contact(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:190'],
            'subject' => ['required', 'string', 'max:200'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'tenant_slug' => ['nullable', 'string', 'max:120'],
            'website' => ['nullable', 'size:0'],
        ]);
        $tenantId = null;
        if (!empty($validated['tenant_slug'])) {
            $tenant = DB::table('tenants')->where('slug', $validated['tenant_slug'])->where('status', 'active')->first();
            abort_if(!$tenant, 404, 'School workspace not found.');
            $tenantId = $tenant->id;
        }
        unset($validated['tenant_slug']);
        unset($validated['website']);
        $id = (string) str()->uuid();
        try {
            DB::table('contact_messages')->insert([...$validated, 'id' => $id, 'tenant_id' => $tenantId, 'status' => 'new', 'created_at' => now(), 'updated_at' => now()]);
        } catch (QueryException $exception) {
            report($exception);
            return response()->json(['success' => false, 'message' => 'The contact service is temporarily unavailable.', 'code' => 'CONTACT_SERVICE_UNAVAILABLE'], 503);
        }
        return response()->json(['success' => true, 'message' => 'Your message has been received.', 'data' => ['reference' => $id]], 201);
    }

    public function cmsPage(Request $request, string $slug): JsonResponse
    {
        $validated = $request->validate(['tenant_slug' => ['required', 'string', 'max:100']]);
        $tenant = DB::table('tenants')->where('slug', $validated['tenant_slug'])->where('status', 'active')->first();
        abort_if(!$tenant, 404, 'School workspace not found.');
        $page = DB::table('cms_pages')
            ->where('cms_pages.tenant_id', $tenant->id)
            ->where('cms_pages.slug', $slug)
            ->where('cms_pages.status', 'published')
            ->first(['cms_pages.id', 'cms_pages.slug', 'cms_pages.page_type', 'cms_pages.website_id']);
        abort_if(!$page, 404, 'Published page not found.');
        $translation = DB::table('cms_page_translations')->where('tenant_id', $tenant->id)->where('page_id', $page->id)->where('locale', 'en')->first(['title', 'summary']);
        $version = DB::table('cms_page_versions')->where('tenant_id', $tenant->id)->where('page_id', $page->id)->where('status', 'published')->orderByDesc('version')->first(['id', 'version']);
        $blocks = $version ? DB::table('cms_page_blocks')->where('tenant_id', $tenant->id)->where('page_version_id', $version->id)->where('locale', 'en')->orderBy('display_order')->get(['block_key', 'block_type', 'payload', 'display_order'])->map(function ($block) {
            if (is_string($block->payload)) $block->payload = json_decode($block->payload, true) ?: [];
            return $block;
        }) : collect();
        return response()->json(['success' => true, 'data' => ['page' => $page, 'translation' => $translation, 'version' => $version, 'blocks' => $blocks]]);
    }

    public function content(Request $request, string $type): JsonResponse
    {
        $validated = $request->validate(['tenant_slug' => ['required', 'string', 'max:100']]);
        $tenant = DB::table('tenants')->where('slug', $validated['tenant_slug'])->where('status', 'active')->first();
        abort_if(!$tenant, 404, 'School workspace not found.');
        $query = match ($type) {
            'news' => DB::table('cms_articles')->where('tenant_id', $tenant->id)->where('status', 'published')->orderByDesc('published_at')->select(['slug', 'status', 'published_at']),
            'events' => DB::table('public_event_publications')->where('tenant_id', $tenant->id)->where('status', 'published')->orderBy('starts_at')->select(['title', 'starts_at', 'status']),
            'announcements' => DB::table('announcements')->where('tenant_id', $tenant->id)->whereIn('status', ['published', 'active'])->orderByDesc('published_at')->select(['announcement_type', 'status', 'published_at']),
            'faq' => DB::table('website_faqs')->where('tenant_id', $tenant->id)->where('status', 'published')->orderBy('display_order')->select(['question_en', 'answer_en', 'display_order']),
            'courses' => DB::table('lms_courses')->where('tenant_id', $tenant->id)->where('status', 'published')->whereIn('visibility', ['public', 'catalog'])->orderBy('title_en')->select(['slug', 'title_en', 'short_description', 'difficulty']),
            default => null,
        };
        abort_if(!$query, 404, 'Public content type not found.');
        return response()->json(['success' => true, 'data' => ['type' => $type, 'items' => $query->limit(50)->get()]]);
    }

    public function verifyCertificate(string $token): JsonResponse
    {
        abort_if(!preg_match('/^[A-Za-z0-9]{48}$/', $token), 404, 'Certificate not found.');
        $certificate = DB::table('certificate_verification_tokens as verification')
            ->join('certificates', 'certificates.id', '=', 'verification.certificate_id')
            ->join('tenants', 'tenants.id', '=', 'verification.tenant_id')
            ->leftJoin('certificate_types', 'certificate_types.id', '=', 'certificates.certificate_type_id')
            ->where('verification.token_hash', hash('sha256', $token))
            ->whereNull('verification.revoked_at')
            ->where(function ($query): void {
                $query->whereNull('verification.expires_at')->orWhere('verification.expires_at', '>', now());
            })
            ->first(['certificates.certificate_number', 'certificates.status', 'certificates.issued_at', 'certificate_types.name as certificate_type', 'tenants.name as school_name']);
        abort_if(!$certificate, 404, 'Certificate not found or no longer valid.');
        return response()->json(['success' => true, 'data' => ['certificate' => $certificate, 'verified' => true]]);
    }

    public function verifyAdmitCard(string $token): JsonResponse
    {
        abort_if(!preg_match('/^[A-Za-z0-9]{48}$/', $token), 404, 'Admit card not found.');
        $card = DB::table('examination_verification_tokens as verification')
            ->join('examination_admit_cards as cards', 'cards.id', '=', 'verification.admit_card_id')
            ->join('examination_registrations as registrations', 'registrations.id', '=', 'cards.registration_id')
            ->join('examinations', 'examinations.id', '=', 'registrations.examination_id')
            ->join('examination_groups', 'examination_groups.id', '=', 'examinations.group_id')
            ->join('tenants', 'tenants.id', '=', 'verification.tenant_id')
            ->where('verification.token_hash', hash('sha256', $token))
            ->where('verification.expires_at', '>', now())
            ->where('cards.status', 'issued')
            ->first(['cards.card_reference', 'cards.status', 'examinations.name as examination_name', 'examination_groups.name as examination_group', 'examination_groups.examination_starts_on as examination_starts_on', 'tenants.name as school_name']);
        abort_if(!$card, 404, 'Admit card not found or no longer valid.');
        return response()->json(['success' => true, 'data' => ['admit_card' => $card, 'verified' => true]]);
    }
}
