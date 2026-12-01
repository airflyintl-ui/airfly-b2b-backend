<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GroupFareOfferDate;
use App\Models\GroupFareRequest;
use App\Models\GroupFareRequestDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AdminGroupFareRequestController extends Controller
{
    /**
     * Admin: View All Group Fare Requests
     */
    public function index()
    {
        $requests = GroupFareRequest::with([
            'offer',
            'offerDate',
            'agent',
            'documents',
        ])
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'requests' => $requests,
        ]);
    }

    /**
     * Admin: View Single Request
     */
    public function show($id)
    {
        $groupRequest = GroupFareRequest::with([
            'offer',
            'offerDate',
            'agent',
            'documents',
        ])->findOrFail($id);

        return response()->json([
            'success' => true,
            'request' => $groupRequest,
        ]);
    }

    /**
     * Admin: Preview Legacy Single Uploaded Document
     */
    public function documentPreview($id)
    {
        $groupRequest = GroupFareRequest::findOrFail($id);

        $path = $this->getValidDocumentPath($groupRequest);

        return $this->previewStoredDocument($path);
    }

    /**
     * Admin: Download Legacy Single Uploaded Document
     */
    public function documentDownload($id)
    {
        $groupRequest = GroupFareRequest::findOrFail($id);

        $path = $this->getValidDocumentPath($groupRequest);

        return Storage::download(
            $path,
            basename($path),
            [
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }

    /**
     * Admin: Preview One Document From Multiple Uploads
     */
    public function multipleDocumentPreview($id, $documentId)
    {
        $document = $this->getRequestDocument($id, $documentId);

        $path = $this->getValidMultipleDocumentPath($document);

        return $this->previewStoredDocument($path);
    }

    /**
     * Admin: Download One Document From Multiple Uploads
     */
    public function multipleDocumentDownload($id, $documentId)
    {
        $document = $this->getRequestDocument($id, $documentId);

        $path = $this->getValidMultipleDocumentPath($document);

        return Storage::download(
            $path,
            $document->original_name ?: basename($path),
            [
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }

    /**
     * Find a document belonging to the specified request.
     */
    private function getRequestDocument($requestId, $documentId)
    {
        return GroupFareRequestDocument::where(
            'group_fare_request_id',
            $requestId
        )
            ->where('id', $documentId)
            ->firstOrFail();
    }

    /**
     * Validate a multiple-upload document path.
     */
    private function getValidMultipleDocumentPath(
        GroupFareRequestDocument $document
    ): string {
        $path = $document->document_path;

        abort_if(
            empty($path) ||
            !str_starts_with($path, 'group-fare-documents/'),
            404,
            'Invalid document path.'
        );

        abort_unless(
            Storage::exists($path),
            404,
            'Uploaded document not found.'
        );

        return $path;
    }

    /**
     * Preview a stored PDF or image document.
     */
    private function previewStoredDocument(string $path)
    {
        $mimeType = Storage::mimeType($path);

        $allowedMimeTypes = [
            'application/pdf',
            'image/jpeg',
            'image/png',
        ];

        abort_unless(
            in_array($mimeType, $allowedMimeTypes, true),
            404,
            'Unsupported document format.'
        );

        return Storage::response(
            $path,
            basename($path),
            [
                'Content-Type' => $mimeType,
                'Content-Disposition' => 'inline; filename="' .
                    basename($path) . '"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }

    /**
     * Validate the legacy stored document path.
     */
    private function getValidDocumentPath(
        GroupFareRequest $groupRequest
    ): string {
        $path = $groupRequest->document_path;

        abort_if(
            empty($path) ||
            !str_starts_with($path, 'group-fare-documents/'),
            404,
            'No uploaded document found.'
        );

        abort_unless(
            Storage::exists($path),
            404,
            'Uploaded document not found.'
        );

        return $path;
    }

    /**
     * Admin: Approve or Reject Request
     */
    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => [
                'required',
                Rule::in(['approved', 'rejected']),
            ],
            'admin_note' => [
                'nullable',
                'string',
                'max:2000',
                Rule::requiredIf(
                    fn () => $request->input('status') === 'rejected'
                ),
            ],
        ]);

        return DB::transaction(function () use ($validated, $id) {

            // Lock the request to prevent duplicate processing.
            $groupRequest = GroupFareRequest::lockForUpdate()
                ->findOrFail($id);

            if ($groupRequest->status !== 'pending') {
                return response()->json([
                    'success' => false,
                    'message' => 'This request has already been processed.',
                ], 422);
            }

            if ($validated['status'] === 'approved') {

                // Lock the parent offer.
                $offer = $groupRequest->offer()
                    ->lockForUpdate()
                    ->first();

                if (!$offer || $offer->status !== 'published') {
                    return response()->json([
                        'success' => false,
                        'message' => 'Offer is unavailable.',
                    ], 422);
                }

                if ($groupRequest->group_fare_offer_date_id) {

                    // Date-wise request: use the selected date's seats.
                    $offerDate = GroupFareOfferDate::where(
                        'id',
                        $groupRequest->group_fare_offer_date_id
                    )
                        ->where('group_fare_offer_id', $offer->id)
                        ->lockForUpdate()
                        ->first();

                    if (
                        !$offerDate ||
                        !$offerDate->is_active ||
                        $offerDate->available_seats <
                            $groupRequest->passenger_count
                    ) {
                        return response()->json([
                            'success' => false,
                            'message' =>
                                'Selected departure date is unavailable or seats are insufficient.',
                        ], 422);
                    }

                    // Reduce seats only from the selected date.
                    $offerDate->decrement(
                        'available_seats',
                        $groupRequest->passenger_count
                    );

                } else {

                    // Legacy request: use the parent offer's seats.
                    if (
                        $offer->available_seats <
                        $groupRequest->passenger_count
                    ) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Offer seats are insufficient.',
                        ], 422);
                    }

                    $offer->decrement(
                        'available_seats',
                        $groupRequest->passenger_count
                    );
                }
            }

            // Update request status and admin note.
            $groupRequest->status = $validated['status'];
            $groupRequest->admin_note = $validated['admin_note'] ?? null;
            $groupRequest->save();

            return response()->json([
                'success' => true,
                'message' => 'Group Fare Request ' .
                    ucfirst($validated['status']) . ' Successfully',
                'request' => $groupRequest->fresh([
                    'offer',
                    'offerDate',
                    'agent',
                    'documents',
                ]),
            ]);
        });
    }
}
