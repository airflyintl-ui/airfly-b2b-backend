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
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class AgentGroupFareController extends Controller
{
    /**
     * Send Group Fare Request notification through Brevo.
     * Notification errors must not affect the saved request.
     */
    private function sendGroupFareNotification(
        GroupFareRequest $groupFareRequest
    ): void {
        $apiKey = config('services.brevo.api_key');
        $endpoint = config('services.brevo.endpoint');

        if (empty($apiKey) || empty($endpoint)) {
            Log::error('Airfly Group Fare notification skipped: Brevo configuration missing.', [
                'request_id' => $groupFareRequest->id,
            ]);
            return;
        }

        try {
            $agent = $groupFareRequest->agent
                ?? null;

            $offer = $groupFareRequest->offer;
            $offerDate = $groupFareRequest->offerDate;

            $passengerNames = $groupFareRequest->passengers
                ->pluck('passenger_name')
                ->values()
                ->all();

            $passengerList = !empty($passengerNames)
                ? implode("\n", $passengerNames)
                : 'Not available';

            $departureDate = $groupFareRequest->departure_date_snapshot
                ? $groupFareRequest->departure_date_snapshot
                : 'Not available';

            $airline = $groupFareRequest->airline_name_snapshot
                ?: ($offer->airline_name ?? 'Not available');

            $flightNumber = $groupFareRequest->flight_number_snapshot
                ?: 'Not available';

            $fare = $groupFareRequest->fare_snapshot
                ?? 'Not available';

            $currency = $groupFareRequest->currency_snapshot
                ?: 'Not available';

            $agencyName = $agent->agency_name
                ?? 'Not available';

            $ownerName = $agent->owner_name
                ?? 'Not available';

            $agencyEmail = $agent->email
                ?? 'Not available';

            $agencyPhone = $agent->mobile
                ?? 'Not available';

            $contactEmail = $groupFareRequest->contact_email
                ?: 'Not provided';

            $offerId = $offer->id
                ?? $groupFareRequest->group_fare_offer_id;

            $dateId = $offerDate->id
                ?? $groupFareRequest->group_fare_offer_date_id
                ?? 'Legacy offer';

            $textContent =
                "A new Group Fare Request has been submitted on the Airfly B2B Portal.\n\n" .

                "REQUEST DETAILS\n" .
                "Request ID: {$groupFareRequest->id}\n" .
                "Offer ID: {$offerId}\n" .
                "Offer Date ID: {$dateId}\n" .
                "Status: {$groupFareRequest->status}\n\n" .

                "AGENCY DETAILS\n" .
                "Agency Name: {$agencyName}\n" .
                "Owner Name: {$ownerName}\n" .
                "Agency Email: {$agencyEmail}\n" .
                "Agency Phone: {$agencyPhone}\n\n" .

                "FLIGHT DETAILS\n" .
                "Airline: {$airline}\n" .
                "Flight Number: {$flightNumber}\n" .
                "Departure Date: {$departureDate}\n" .
                "Fare: {$fare} {$currency}\n\n" .

                "PASSENGER DETAILS\n" .
                "Passenger Count: {$groupFareRequest->passenger_count}\n" .
                "Passenger Names:\n{$passengerList}\n\n" .

                "CONTACT DETAILS\n" .
                "Contact Person: {$groupFareRequest->contact_person}\n" .
                "Contact Number: {$groupFareRequest->contact_number}\n" .
                "Contact Email: {$contactEmail}\n\n" .

                "Please review this request from the Airfly Admin Panel.";

            $response = Http::withHeaders([
                'api-key' => $apiKey,
                'accept' => 'application/json',
                'content-type' => 'application/json',
            ])
                ->timeout(20)
                ->post($endpoint, [
                    'sender' => [
                        'name' => 'Airfly International',
                        'email' => 'airflyintl@gmail.com',
                    ],
                    'to' => [
                        [
                            'email' => 'airflyintl@gmail.com',
                            'name' => 'Airfly International',
                        ],
                    ],
                    'subject' => 'New Group Fare Request - Airfly B2B Portal',
                    'textContent' => $textContent,
                ]);

            if (!$response->successful()) {
                Log::error('Airfly Group Fare notification failed.', [
                    'request_id' => $groupFareRequest->id,
                    'status' => $response->status(),
                    'response' => $response->json(),
                ]);
            }
        } catch (Throwable $e) {
            Log::error('Airfly Group Fare notification exception.', [
                'request_id' => $groupFareRequest->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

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

            'document' =>
                'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',

            'documents' =>
                'nullable|array|max:10',

            'documents.*' =>
                'required|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        if (
            count($validated['passenger_names']) !==
            (int) $validated['passenger_count']
        ) {
            throw ValidationException::withMessages([
                'passenger_names' =>
                    'Passenger count must match the number of passenger names.',
            ]);
        }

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
            if ($request->hasFile('document')) {
                $file = $request->file('document');

                $documentPath = $file->store(
                    'group-fare-documents'
                );

                $uploadedPaths[] = $documentPath;

                $uploadedDocuments[] = [
                    'document_path' => $documentPath,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType()
                        ?: $file->getClientMimeType(),
                    'file_size' => $file->getSize(),
                ];
            }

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

                foreach ($validated['passenger_names'] as $passengerName) {
                    GroupFareRequestPassenger::create([
                        'group_fare_request_id' =>
                            $groupFareRequest->id,

                        'passenger_name' =>
                            trim($passengerName),
                    ]);
                }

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
        } catch (Throwable $exception) {
            if (!empty($uploadedPaths)) {
                Storage::delete($uploadedPaths);
            }

            throw $exception;
        }

        // Load all required details after the database transaction commits.
        $groupFareRequest->load([
            'offer',
            'offerDate',
            'passengers',
            'documents',
            'agent',
        ]);

        // Send admin notification after successful database save.
        $this->sendGroupFareNotification($groupFareRequest);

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
