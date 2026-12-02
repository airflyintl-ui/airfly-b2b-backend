<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GroupFareOffer;
use App\Models\GroupFareOfferDate;
use App\Models\GroupFareRequest;
use App\Models\GroupFareRequestDocument;
use App\Models\GroupFareRequestPassenger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class AgentGroupFareController extends Controller
{
    /**
     * Hide inventory information from agent responses.
     */
    private function hideInventoryFields($model): void
    {
        if (!$model) {
            return;
        }

        $model->makeHidden([
            'total_seats',
            'available_seats',
        ]);
    }

    /**
     * Hide inventory information from a request response.
     */
    private function hideRequestInventoryFields(
        GroupFareRequest $groupFareRequest
    ): void {
        $groupFareRequest->makeHidden([
            'total_seats_snapshot',
            'available_seats_snapshot',
        ]);

        $this->hideInventoryFields($groupFareRequest->offer);
        $this->hideInventoryFields($groupFareRequest->offerDate);
    }

    /**
     * Agent: View Published Group Fare Offers.
     *
     * Seat inventory is never exposed to agents.
     */
    public function index()
    {
        $today = now()->toDateString();

        $offers = GroupFareOffer::with([
            'dates' => function ($query) use ($today) {
                $query->where('is_active', true)
                    ->whereDate('departure_date', '>=', $today)
                    ->orderBy('departure_date');
            },
        ])
            ->where('status', 'published')
            ->where(function ($query) use ($today) {
                $query->whereHas('dates', function ($dateQuery) use ($today) {
                    $dateQuery->where('is_active', true)
                        ->whereDate('departure_date', '>=', $today);
                })->orWhere(function ($legacyQuery) use ($today) {
                    $legacyQuery->whereDoesntHave('dates')
                        ->whereDate('departure_date', '>=', $today);
                });
            })
            ->latest()
            ->get();

        $offers->each(function ($offer) {
            $this->hideInventoryFields($offer);

            $offer->dates->each(function ($date) {
                $this->hideInventoryFields($date);
            });
        });

        return response()->json([
            'success' => true,
            'offers' => $offers,
        ]);
    }

    /**
     * Agent: Submit Group Fare Request.
     *
     * Passenger names are stored separately.
     * Maximum 10 documents in total, including legacy document field.
     * Inventory is checked by Admin during approval.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'group_fare_offer_id' =>
                'required|integer|exists:group_fare_offers,id',

            'group_fare_offer_date_id' =>
                'nullable|integer|exists:group_fare_offer_dates,id',

            'passenger_count' =>
                'required|integer|min:1',

            'passenger_names' =>
                'required|array|min:1|max:100',

            'passenger_names.*' =>
                'required|string|max:255',

            'contact_person' =>
                'required|string|max:255',

            'contact_number' =>
                'required|string|max:30',

            'contact_email' =>
                'nullable|email|max:255',

            // Legacy single-document support.
            'document' =>
                'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',

            // Multiple-document support.
            'documents' =>
                'nullable|array|max:10',

            'documents.*' =>
                'required|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        // Passenger count must match the submitted passenger names.
        if (
            count($validated['passenger_names']) !==
            (int) $validated['passenger_count']
        ) {
            throw ValidationException::withMessages([
                'passenger_names' =>
                    'Passenger count must match the number of passenger names.',
            ]);
        }

        // Count legacy and multiple documents together.
        $legacyDocumentCount = $request->hasFile('document') ? 1 : 0;

        $multipleDocuments = $request->file('documents', []) ?? [];

        $multipleDocumentCount = count($multipleDocuments);

        if (($legacyDocumentCount + $multipleDocumentCount) > 10) {
            throw ValidationException::withMessages([
                'documents' =>
                    'A maximum of 10 documents can be uploaded per request.',
            ]);
        }

        $uploadedPaths = [];
        $documentPath = null;
        $uploadedDocuments = [];

        try {
            // Preserve legacy single-document support.
            if ($request->hasFile('document')) {
                $file = $request->file('document');

                $documentPath = $file->store(
                    'group-fare-documents'
                );

                $uploadedPaths[] = $documentPath;

                // Also save the legacy file in the new documents table.
                $uploadedDocuments[] = [
                    'document_path' => $documentPath,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType()
                        ?: $file->getClientMimeType(),
                    'file_size' => $file->getSize(),
                ];
            }

            // Store all multiple documents.
            foreach ($multipleDocuments as $file) {
                $path = $file->store(
                    'group-fare-documents'
                );

                $uploadedPaths[] = $path;

                $uploadedDocuments[] = [
                    'document_path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType()
                        ?: $file->getClientMimeType(),
                    'file_size' => $file->getSize(),
                ];
            }

            $groupFareRequest = DB::transaction(function () use (
                $validated,
                $request,
                $documentPath,
                $uploadedDocuments
            ) {
                $offer = GroupFareOffer::where(
                    'id',
                    $validated['group_fare_offer_id']
                )
                    ->where('status', 'published')
                    ->lockForUpdate()
                    ->first();

                if (!$offer) {
                    throw ValidationException::withMessages([
                        'group_fare_offer_id' =>
                            'This Group Fare Offer is not available.',
                    ]);
                }

                $hasDateEntries = $offer->dates()->exists();

                $date = null;

                if ($hasDateEntries) {
                    if (empty($validated['group_fare_offer_date_id'])) {
                        throw ValidationException::withMessages([
                            'group_fare_offer_date_id' =>
                                'Please select a departure date.',
                        ]);
                    }

                    $date = GroupFareOfferDate::where(
                        'id',
                        $validated['group_fare_offer_date_id']
                    )
                        ->where('group_fare_offer_id', $offer->id)
                        ->where('is_active', true)
                        ->whereDate(
                            'departure_date',
                            '>=',
                            now()->toDateString()
                        )
                        ->lockForUpdate()
                        ->first();

                    if (!$date) {
                        throw ValidationException::withMessages([
                            'group_fare_offer_date_id' =>
                                'The selected departure date is not available.',
                        ]);
                    }
                } else {
                    // Backward compatibility for legacy single-date offers.
                    if (!empty($validated['group_fare_offer_date_id'])) {
                        throw ValidationException::withMessages([
                            'group_fare_offer_date_id' =>
                                'The selected date does not belong to this offer.',
                        ]);
                    }

                    if (
                        !$offer->departure_date ||
                        $offer->departure_date->toDateString() <
                        now()->toDateString()
                    ) {
                        throw ValidationException::withMessages([
                            'group_fare_offer_id' =>
                                'The departure date is not available.',
                        ]);
                    }
                }

                // Preserve request-time flight and fare information.
                $departureDate = $date
                    ? $date->departure_date
                    : $offer->departure_date;

                if (!$departureDate) {
                    throw ValidationException::withMessages([
                        'group_fare_offer_date_id' =>
                            'A valid departure date is required.',
                    ]);
                }

                $snapshot = [
                    'departure_date_snapshot' =>
                        $departureDate->format('Y-m-d'),

                    'airline_name_snapshot' => $date
                        ? $date->airline_name
                        : $offer->airline_name,

                    'flight_number_snapshot' =>
                        $date?->flight_number,

                    'fare_snapshot' => $date
                        ? $date->fare
                        : $offer->fare,

                    'currency_snapshot' => $date
                        ? $date->currency
                        : $offer->currency,

                    'flight_type_snapshot' =>
                        $date?->flight_type,

                    'transit_hours_snapshot' =>
                        $date?->transit_hours,

                    'transit_minutes_snapshot' =>
                        $date?->transit_minutes,

                    'connection_type_snapshot' =>
                        $date?->connection_type,

                    'stops_snapshot' =>
                        $date?->stops,

                    'total_seats_snapshot' => $date
                        ? $date->total_seats
                        : $offer->total_seats,

                    'available_seats_snapshot' => $date
                        ? $date->available_seats
                        : $offer->available_seats,
                ];

                $groupFareRequest = new GroupFareRequest();

                $groupFareRequest->forceFill(array_merge([
                    'group_fare_offer_id' => $offer->id,

                    'group_fare_offer_date_id' =>
                        $date?->id,

                    'agent_id' => $request->user()->id,

                    'passenger_count' =>
                        $validated['passenger_count'],

                    'contact_person' =>
                        $validated['contact_person'],

                    'contact_number' =>
                        $validated['contact_number'],

                    'contact_email' =>
                        $validated['contact_email'] ?? null,

                    'document_path' => $documentPath,

                    'status' => 'pending',
                ], $snapshot));

                $groupFareRequest->save();

                // Save every passenger name.
                foreach ($validated['passenger_names'] as $passengerName) {
                    GroupFareRequestPassenger::create([
                        'group_fare_request_id' =>
                            $groupFareRequest->id,

                        'passenger_name' =>
                            trim($passengerName),
                    ]);
                }

                // Save all document records.
                foreach ($uploadedDocuments as $document) {
                    GroupFareRequestDocument::create(array_merge(
                        $document,
                        [
                            'group_fare_request_id' =>
                                $groupFareRequest->id,
                        ]
                    ));
                }

                return $groupFareRequest;
            });
        } catch (\Throwable $exception) {
            // Remove uploaded files if the database operation fails.
            if (!empty($uploadedPaths)) {
                Storage::delete($uploadedPaths);
            }

            throw $exception;
        }

        $groupFareRequest->load([
            'offer',
            'offerDate',
            'passengers',
            'documents',
        ]);

        $this->hideRequestInventoryFields($groupFareRequest);

        return response()->json([
            'success' => true,
            'message' => 'Group Fare Request Submitted Successfully',
            'request' => $groupFareRequest,
        ], 201);
    }

    /**
     * Agent: View Own Group Fare Requests.
     */
    public function myRequests(Request $request)
    {
        $requests = GroupFareRequest::with([
            'offer',
            'offerDate',
            'passengers',
            'documents',
        ])
            ->where('agent_id', $request->user()->id)
            ->latest()
            ->get();

        $requests->each(function ($groupFareRequest) {
            $this->hideRequestInventoryFields($groupFareRequest);
        });

        return response()->json([
            'success' => true,
            'requests' => $requests,
        ]);
    }
}
