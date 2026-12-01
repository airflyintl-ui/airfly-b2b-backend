<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GroupFareOffer;
use App\Models\GroupFareOfferDate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminGroupFareController extends Controller
{
    /**
     * Admin: List All Group Fare Offers
     */
    public function index()
    {
        $offers = GroupFareOffer::with('dates')
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'offers' => $offers,
        ]);
    }

    /**
     * Admin: Add New Group Fare Offer
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'origin' => 'required|string|max:10',
            'destination' => 'required|string|max:10',
            'notice_text' => 'nullable|string',
            'description' => 'nullable|string',
            'terms_conditions' => 'nullable|string',

            // Legacy single-fare support
            'airline_name' => 'required_without:dates|string|max:255',
            'departure_date' => 'required_without:dates|date',
            'fare' => 'required_without:dates|numeric|min:0',
            'currency' => 'required_without:dates|string|max:10',
            'total_seats' => 'required_without:dates|integer|min:0',
            'available_seats' => 'required_without:dates|integer|min:0',

            'return_date' => 'nullable|date',
            'status' => [
                'sometimes',
                Rule::in(['draft', 'published', 'unpublished']),
            ],

            // Multiple date-wise fares
            'dates' => 'sometimes|required|array|min:1',
            'dates.*.departure_date' => 'required_with:dates|date',
            'dates.*.airline_name' => 'required_with:dates|string|max:255',
            'dates.*.flight_number' => 'required_with:dates|string|max:50',
            'dates.*.fare' => 'required_with:dates|numeric|min:0',
            'dates.*.currency' => 'required_with:dates|string|max:10',
            'dates.*.flight_type' => [
                'required_with:dates',
                Rule::in(['Morning', 'Day', 'Evening', 'Night']),
            ],
            'dates.*.transit_hours' => 'required_with:dates|integer|min:0|max:65535',
            'dates.*.transit_minutes' => 'required_with:dates|integer|min:0|max:59',
            'dates.*.connection_type' => [
                'required_with:dates',
                Rule::in(['Direct', 'Connecting']),
            ],
            'dates.*.stops' => 'required_with:dates|integer|min:0|max:255',
            'dates.*.total_seats' => 'required_with:dates|integer|min:0',
            'dates.*.available_seats' => 'required_with:dates|integer|min:0',
            'dates.*.is_active' => 'sometimes|boolean',
        ]);

        $dates = $validated['dates'] ?? [];

        // Validate seat capacity for each date.
        foreach ($dates as $index => $date) {
            if ($date['available_seats'] > $date['total_seats']) {
                throw ValidationException::withMessages([
                    "dates.$index.available_seats" =>
                        'Available seats cannot exceed total seats.',
                ]);
            }
        }

        if (
            !empty($validated['return_date']) &&
            !empty($dates) &&
            $validated['return_date'] < $dates[0]['departure_date']
        ) {
            throw ValidationException::withMessages([
                'return_date' => 'Return date cannot be before departure date.',
            ]);
        }

        $offer = DB::transaction(function () use ($validated, $dates) {
            $firstDate = $dates[0] ?? null;

            $offerData = [
                'origin' => strtoupper($validated['origin']),
                'destination' => strtoupper($validated['destination']),
                'notice_text' => $validated['notice_text'] ?? null,
                'description' => $validated['description'] ?? null,
                'terms_conditions' => $validated['terms_conditions'] ?? null,
                'return_date' => $validated['return_date'] ?? null,
                'status' => $validated['status'] ?? 'draft',

                // Keep legacy columns populated for compatibility.
                'airline_name' => trim(
                    $firstDate['airline_name'] ?? $validated['airline_name']
                ),
                'departure_date' => $firstDate['departure_date']
                    ?? $validated['departure_date'],
                'fare' => $firstDate['fare'] ?? $validated['fare'],
                'currency' => $firstDate['currency'] ?? $validated['currency'],
                'total_seats' => $firstDate['total_seats']
                    ?? $validated['total_seats'],
                'available_seats' => $firstDate['available_seats']
                    ?? $validated['available_seats'],
            ];

            $offer = GroupFareOffer::create($offerData);

            foreach ($dates as $date) {
                $offer->dates()->create(
                    $this->prepareDateData($date)
                );
            }

            return $offer;
        });

        return response()->json([
            'success' => true,
            'message' => 'Group Fare Offer Added Successfully',
            'offer' => $offer->fresh()->load('dates'),
        ], 201);
    }

    /**
     * Admin: View Single Offer
     */
    public function show($id)
    {
        $offer = GroupFareOffer::with('dates')->findOrFail($id);

        return response()->json([
            'success' => true,
            'offer' => $offer,
        ]);
    }

    /**
     * Admin: Update Group Fare Offer
     */
    public function update(Request $request, $id)
    {
        $offer = GroupFareOffer::findOrFail($id);

        $validated = $request->validate([
            'origin' => 'sometimes|required|string|max:10',
            'destination' => 'sometimes|required|string|max:10',
            'notice_text' => 'sometimes|nullable|string',
            'description' => 'sometimes|nullable|string',
            'terms_conditions' => 'sometimes|nullable|string',
            'return_date' => 'sometimes|nullable|date',

            // Legacy single-fare support
            'airline_name' => 'sometimes|required|string|max:255',
            'departure_date' => 'sometimes|required|date',
            'fare' => 'sometimes|required|numeric|min:0',
            'currency' => 'sometimes|required|string|max:10',
            'total_seats' => 'sometimes|required|integer|min:0',
            'available_seats' => 'sometimes|required|integer|min:0',

            'status' => [
                'sometimes',
                Rule::in(['draft', 'published', 'unpublished']),
            ],

            // Multiple date-wise fares
            'dates' => 'sometimes|required|array|min:1',
            'dates.*.id' => 'sometimes|integer',
            'dates.*.departure_date' => 'required_with:dates|date',
            'dates.*.airline_name' => 'required_with:dates|string|max:255',
            'dates.*.flight_number' => 'required_with:dates|string|max:50',
            'dates.*.fare' => 'required_with:dates|numeric|min:0',
            'dates.*.currency' => 'required_with:dates|string|max:10',
            'dates.*.flight_type' => [
                'required_with:dates',
                Rule::in(['Morning', 'Day', 'Evening', 'Night']),
            ],
            'dates.*.transit_hours' => 'required_with:dates|integer|min:0|max:65535',
            'dates.*.transit_minutes' => 'required_with:dates|integer|min:0|max:59',
            'dates.*.connection_type' => [
                'required_with:dates',
                Rule::in(['Direct', 'Connecting']),
            ],
            'dates.*.stops' => 'required_with:dates|integer|min:0|max:255',
            'dates.*.total_seats' => 'required_with:dates|integer|min:0',
            'dates.*.available_seats' => 'required_with:dates|integer|min:0',
            'dates.*.is_active' => 'sometimes|boolean',
        ]);

        // Validate parent-level seat capacity.
        $totalSeats = $validated['total_seats'] ?? $offer->total_seats;
        $availableSeats = $validated['available_seats'] ?? $offer->available_seats;

        if ($availableSeats > $totalSeats) {
            throw ValidationException::withMessages([
                'available_seats' =>
                    'Available seats cannot exceed total seats.',
            ]);
        }

        // Validate date-wise seat capacity and date ownership.
        foreach (($validated['dates'] ?? []) as $index => $date) {
            if ($date['available_seats'] > $date['total_seats']) {
                throw ValidationException::withMessages([
                    "dates.$index.available_seats" =>
                        'Available seats cannot exceed total seats.',
                ]);
            }

            if (!empty($date['id'])) {
                $belongsToOffer = GroupFareOfferDate::where('id', $date['id'])
                    ->where('group_fare_offer_id', $offer->id)
                    ->exists();

                if (!$belongsToOffer) {
                    throw ValidationException::withMessages([
                        "dates.$index.id" =>
                            'The selected date does not belong to this offer.',
                    ]);
                }
            }
        }

        $departureDate = $validated['departure_date']
            ?? $offer->departure_date->format('Y-m-d');

        $returnDate = $validated['return_date']
            ?? $offer->return_date?->format('Y-m-d');

        if ($returnDate && $returnDate < $departureDate) {
            throw ValidationException::withMessages([
                'return_date' =>
                    'Return date cannot be before departure date.',
            ]);
        }

        DB::transaction(function () use ($offer, $validated) {
            $offerData = collect($validated)->except('dates')->all();

            if (isset($offerData['origin'])) {
                $offerData['origin'] = strtoupper($offerData['origin']);
            }

            if (isset($offerData['destination'])) {
                $offerData['destination'] = strtoupper($offerData['destination']);
            }

            if (isset($offerData['airline_name'])) {
                $offerData['airline_name'] = trim($offerData['airline_name']);
            }

            // Update the legacy parent offer fields.
            if (!empty($validated['dates'])) {
                $firstDate = $validated['dates'][0];

                $offerData['airline_name'] = trim($firstDate['airline_name']);
                $offerData['departure_date'] = $firstDate['departure_date'];
                $offerData['fare'] = $firstDate['fare'];
                $offerData['currency'] = $firstDate['currency'];
                $offerData['total_seats'] = $firstDate['total_seats'];
                $offerData['available_seats'] = $firstDate['available_seats'];
            }

            if (!empty($offerData)) {
                $offer->update($offerData);
            }

            // Update existing date entries or create new ones.
            // Omitted dates are deliberately NOT deleted.
            foreach (($validated['dates'] ?? []) as $date) {
                $dateId = $date['id'] ?? null;

                $dateData = $this->prepareDateData($date);

                if ($dateId) {
                    $offer->dates()
                        ->where('id', $dateId)
                        ->update($dateData);
                } else {
                    $offer->dates()->create($dateData);
                }
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Group Fare Offer Updated Successfully',
            'offer' => $offer->fresh()->load('dates'),
        ]);
    }

    /**
     * Prepare date-wise flight and fare data.
     */
    private function prepareDateData(array $date): array
    {
        return [
            'departure_date' => $date['departure_date'],
            'airline_name' => trim($date['airline_name']),
            'flight_number' => strtoupper(trim($date['flight_number'])),
            'fare' => $date['fare'],
            'currency' => strtoupper($date['currency']),
            'flight_type' => $date['flight_type'],
            'transit_hours' => $date['transit_hours'],
            'transit_minutes' => $date['transit_minutes'],
            'connection_type' => $date['connection_type'],
            'stops' => $date['stops'],
            'total_seats' => $date['total_seats'],
            'available_seats' => $date['available_seats'],
            'is_active' => $date['is_active'] ?? true,
        ];
    }

    /**
     * Admin: Delete Group Fare Offer
     */
    public function destroy($id)
    {
        $offer = GroupFareOffer::findOrFail($id);

        if ($offer->requests()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'This offer has requests and cannot be deleted.',
            ], 422);
        }

        $offer->delete();

        return response()->json([
            'success' => true,
            'message' => 'Group Fare Offer Deleted Successfully',
        ]);
    }
}
