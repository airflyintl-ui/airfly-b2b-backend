<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GroupFareOffer;
use App\Models\GroupFareOfferDate;
use App\Models\GroupFareRequest;
use App\Models\GroupFareRequestDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class AgentGroupFareController extends Controller
{
    /**
     * Agent: View Published Group Fare Offers
     */
    public function index()
    {
        $today = now()->toDateString();

        $offers = GroupFareOffer::with([
            'dates' => function ($query) use ($today) {
                $query->where('is_active', true)
                    ->whereDate('departure_date', '>=', $today)
                    ->where('available_seats', '>', 0)
                    ->orderBy('departure_date');
            },
        ])
            ->where('status', 'published')
            ->where(function ($query) use ($today) {
                $query->whereHas('dates', function ($dateQuery) use ($today) {
                    $dateQuery->where('is_active', true)
                        ->whereDate('departure_date', '>=', $today)
                        ->where('available_seats', '>', 0);
                })->orWhere(function ($legacyQuery) use ($today) {
                    $legacyQuery->whereDoesntHave('dates')
                        ->where('available_seats', '>', 0)
                        ->whereDate('departure_date', '>=', $today);
                });
            })
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'offers' => $offers,
        ]);
    }

    /**
     * Agent: Submit Group Fare Request
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'group_fare_offer_id' => 'required|integer|exists:group_fare_offers,id',
            'group_fare_offer_date_id' => 'nullable|integer|exists:group_fare_offer_dates,id',
            'passenger_count' => 'required|integer|min:1',
            'contact_person' => 'required|string|max:255',
            'contact_number' => 'required|string|max:30',
            'contact_email' => 'nullable|email|max:255',

            // Legacy single-document support
            'document' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',

            // New multiple-document support
            'documents' => 'nullable|array|max:10',
            'documents.*' => 'file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        $uploadedPaths = [];
        $documentPath = null;
        $uploadedDocuments = [];

        try {
            // Preserve support for the old single document field.
            if ($request->hasFile('document')) {
                $documentPath = $request->file('document')
                    ->store('group-fare-documents');

                $uploadedPaths[] = $documentPath;
            }

            // Store all newly uploaded documents.
            foreach ($request->file('documents', []) as $file) {
                $path = $file->store('group-fare-documents');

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

                    if (
                        $validated['passenger_count'] >
                        $date->available_seats
                    ) {
                        throw ValidationException::withMessages([
                            'passenger_count' =>
                                'Requested passengers exceed available seats.',
                        ]);
                    }
                } else {
                    // Backward compatibility for old single-date offers.
                    if (!empty($validated['group_fare_offer_date_id'])) {
                        throw ValidationException::withMessages([
                            'group_fare_offer_date_id' =>
                                'The selected date does not belong to this offer.',
                        ]);
                    }

                    if (
                        $offer->departure_date < now()->toDateString() ||
                        $validated['passenger_count'] >
                        $offer->available_seats
                    ) {
                        throw ValidationException::withMessages([
                            'passenger_count' =>
                                'This Group Fare Offer does not have enough available seats.',
                        ]);
                    }
                }

                // Preserve the request-time flight and fare snapshot.
                $snapshot = [
                    'departure_date_snapshot' => $date
                        ? $date->departure_date->format('Y-m-d')
                        : $offer->departure_date->format('Y-m-d'),

                    'airline_name_snapshot' => $date
                        ? $date->airline_name
                        : $offer->airline_name,

                    'flight_number_snapshot' => $date?->flight_number,

                    'fare_snapshot' => $date
                        ? $date->fare
                        : $offer->fare,

                    'currency_snapshot' => $date
                        ? $date->currency
                        : $offer->currency,

                    'flight_type_snapshot' => $date?->flight_type,
                    'transit_hours_snapshot' => $date?->transit_hours,
                    'transit_minutes_snapshot' => $date?->transit_minutes,
                    'connection_type_snapshot' => $date?->connection_type,
                    'stops_snapshot' => $date?->stops,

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
                    'group_fare_offer_date_id' => $date?->id,
                    'agent_id' => $request->user()->id,
                    'passenger_count' => $validated['passenger_count'],
                    'contact_person' => $validated['contact_person'],
                    'contact_number' => $validated['contact_number'],
                    'contact_email' => $validated['contact_email'] ?? null,
                    'document_path' => $documentPath,
                    'status' => 'pending',
                ], $snapshot));

                $groupFareRequest->save();

                // Save multiple document records linked to this request.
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
            // Remove newly uploaded files if saving fails.
            if (!empty($uploadedPaths)) {
                Storage::delete($uploadedPaths);
            }

            throw $exception;
        }

        return response()->json([
            'success' => true,
            'message' => 'Group Fare Request Submitted Successfully',
            'request' => $groupFareRequest->load([
                'offer',
                'offerDate',
                'documents',
            ]),
        ], 201);
    }

    /**
     * Agent: View Own Group Fare Requests
     */
    public function myRequests(Request $request)
    {
        $requests = GroupFareRequest::with([
            'offer',
            'offerDate',
            'documents',
        ])
            ->where('agent_id', $request->user()->id)
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'requests' => $requests,
        ]);
    }
}
