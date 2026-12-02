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
     * Admin: List all offers.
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
     * Admin: Create offer.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'origin' => 'required|string|max:10',
            'destination' => 'required|string|max:10',

            'notice_text' => 'nullable|string',
            'description' => 'nullable|string',
            'terms_conditions' => 'nullable|string',

            // Legacy single-fare fields.
            'airline_name' => 'nullable|string|max:255',
            'departure_date' => 'nullable|date',
            'fare' => 'nullable|numeric|min:0',
            'currency' => 'nullable|string|max:10',
            'total_seats' => 'nullable|integer|min:0',
            'available_seats' => 'nullable|integer|min:0',

            'return_date' => 'nullable|date',

            'status' => [
                'sometimes',
                Rule::in(['draft', 'published', 'unpublished']),
            ],

            // Date-wise entries.
            'dates' => 'sometimes|required|array|min:1',
            'dates.*.departure_date' => 'required_with:dates|date',
            'dates.*.airline_name' => 'nullable|string|max:255',
            'dates.*.flight_number' => 'nullable|string|max:50',
            'dates.*.fare' => 'nullable|numeric|min:0',
            'dates.*.currency' => 'nullable|string|max:10',

            'dates.*.flight_type' => [
                'nullable',
                Rule::in(['Morning', 'Day', 'Evening', 'Night']),
            ],

            'dates.*.transit_hours' => 'nullable|integer|min:0|max:65535',
            'dates.*.transit_minutes' => 'nullable|integer|min:0|max:59',

            'dates.*.connection_type' => [
                'nullable',
                Rule::in(['Direct', 'Connecting']),
            ],

            'dates.*.stops' => 'nullable|integer|min:0|max:255',
            'dates.*.total_seats' => 'nullable|integer|min:0',
            'dates.*.available_seats' => 'nullable|integer|min:0',
            'dates.*.is_active' => 'sometimes|boolean',
        ]);

        $dates = $validated['dates'] ?? [];
        $status = $validated['status'] ?? 'draft';

        $this->validateSeatCapacity($dates);

        // Use first date row for legacy parent fields.
        $firstDate = $dates[0] ?? [];

        $departureDate = $firstDate['departure_date']
            ?? $validated['departure_date']
            ?? null;

        $this->validateReturnDate(
            $validated['return_date'] ?? null,
            $this->getEarliestDepartureDate($dates, $departureDate)
        );

        $legacy = [
            'airline_name' => $firstDate['airline_name']
                ?? $validated['airline_name']
                ?? null,

            'departure_date' => $departureDate,

            'fare' => $firstDate['fare']
                ?? $validated['fare']
                ?? null,

            'currency' => $firstDate['currency']
                ?? $validated['currency']
                ?? 'BDT',

            'total_seats' => $firstDate['total_seats']
                ?? $validated['total_seats']
                ?? null,

            'available_seats' => $firstDate['available_seats']
                ?? $validated['available_seats']
                ?? null,
        ];

        $this->validateLegacySeatCapacity($legacy);

        $this->validatePublishableData(
            $status,
            $dates,
            $legacy
        );

        $offer = DB::transaction(function () use (
            $validated,
            $dates,
            $legacy,
            $status
        ) {
            $offer = GroupFareOffer::create([
                'origin' => strtoupper(trim($validated['origin'])),
                'destination' => strtoupper(trim($validated['destination'])),

                'notice_text' => $validated['notice_text'] ?? null,
                'description' => $validated['description'] ?? null,
                'terms_conditions' => $validated['terms_conditions'] ?? null,

                'return_date' => $validated['return_date'] ?? null,
                'status' => $status,

                'airline_name' => $legacy['airline_name'],
                'departure_date' => $legacy['departure_date'],
                'fare' => $legacy['fare'],
                'currency' => $legacy['currency'],

                'total_seats' => $legacy['total_seats'],
                'available_seats' => $legacy['available_seats'],
            ]);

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
     * Admin: View one offer.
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
     * Admin: Update existing offer.
     */
    public function update(Request $request, $id)
    {
        $offer = GroupFareOffer::with('dates')->findOrFail($id);

        $validated = $request->validate([
            'origin' => 'sometimes|required|string|max:10',
            'destination' => 'sometimes|required|string|max:10',

            'notice_text' => 'sometimes|nullable|string',
            'description' => 'sometimes|nullable|string',
            'terms_conditions' => 'sometimes|nullable|string',
            'return_date' => 'sometimes|nullable|date',

            // Legacy fields.
            'airline_name' => 'sometimes|nullable|string|max:255',
            'departure_date' => 'sometimes|nullable|date',
            'fare' => 'sometimes|nullable|numeric|min:0',
            'currency' => 'sometimes|nullable|string|max:10',
            'total_seats' => 'sometimes|nullable|integer|min:0',
            'available_seats' => 'sometimes|nullable|integer|min:0',

            'status' => [
                'sometimes',
                Rule::in(['draft', 'published', 'unpublished']),
            ],

            // Date-wise entries.
            'dates' => 'sometimes|required|array|min:1',
            'dates.*.id' => 'sometimes|integer',
            'dates.*.departure_date' => 'required_with:dates|date',

            'dates.*.airline_name' => 'sometimes|nullable|string|max:255',
            'dates.*.flight_number' => 'sometimes|nullable|string|max:50',
            'dates.*.fare' => 'sometimes|nullable|numeric|min:0',
            'dates.*.currency' => 'sometimes|nullable|string|max:10',

            'dates.*.flight_type' => [
                'sometimes',
                'nullable',
                Rule::in(['Morning', 'Day', 'Evening', 'Night']),
            ],

            'dates.*.transit_hours' => 'sometimes|nullable|integer|min:0|max:65535',
            'dates.*.transit_minutes' => 'sometimes|nullable|integer|min:0|max:59',

            'dates.*.connection_type' => [
                'sometimes',
                'nullable',
                Rule::in(['Direct', 'Connecting']),
            ],

            'dates.*.stops' => 'sometimes|nullable|integer|min:0|max:255',
            'dates.*.total_seats' => 'sometimes|nullable|integer|min:0',
            'dates.*.available_seats' => 'sometimes|nullable|integer|min:0',
            'dates.*.is_active' => 'sometimes|boolean',
        ]);

        $dates = $validated['dates'] ?? [];

        // Verify submitted date IDs belong to this offer.
        foreach ($dates as $index => $date) {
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

        // Build complete resulting date list.
        $effectiveDates = $this->buildEffectiveDates(
            $offer,
            $dates
        );

        // Validate all resulting date rows, not only submitted rows.
        $this->validateSeatCapacity($effectiveDates);

        $effectiveLegacy = [
            'airline_name' => array_key_exists('airline_name', $validated)
                ? $validated['airline_name']
                : $offer->airline_name,

            'departure_date' => array_key_exists('departure_date', $validated)
                ? $validated['departure_date']
                : $offer->departure_date?->format('Y-m-d'),

            'fare' => array_key_exists('fare', $validated)
                ? $validated['fare']
                : $offer->fare,

            'currency' => array_key_exists('currency', $validated)
                ? ($validated['currency'] ?? 'BDT')
                : ($offer->currency ?? 'BDT'),

            'total_seats' => array_key_exists('total_seats', $validated)
                ? $validated['total_seats']
                : $offer->total_seats,

            'available_seats' => array_key_exists('available_seats', $validated)
                ? $validated['available_seats']
                : $offer->available_seats,
        ];

        // Parent fields follow first resulting date row.
        if (!empty($effectiveDates)) {
            $firstDate = $effectiveDates[0];

            $effectiveLegacy = [
                'airline_name' => $firstDate['airline_name'] ?? null,
                'departure_date' => $firstDate['departure_date'] ?? null,
                'fare' => $firstDate['fare'] ?? null,
                'currency' => $firstDate['currency'] ?? 'BDT',
                'total_seats' => $firstDate['total_seats'] ?? null,
                'available_seats' => $firstDate['available_seats'] ?? null,
            ];
        }

        $status = $validated['status'] ?? $offer->status;

        $this->validatePublishableData(
            $status,
            $effectiveDates,
            $effectiveLegacy
        );

        $this->validateLegacySeatCapacity($effectiveLegacy);

        $returnDate = array_key_exists('return_date', $validated)
            ? $validated['return_date']
            : $offer->return_date?->format('Y-m-d');

        $departureDate = $this->getEarliestDepartureDate(
            $effectiveDates,
            $effectiveLegacy['departure_date'] ?? null
        );

        $this->validateReturnDate(
            $returnDate,
            $departureDate
        );

        DB::transaction(function () use (
            $offer,
            $validated,
            $effectiveLegacy
        ) {
            $offerData = collect($validated)
                ->except('dates')
                ->all();

            if (isset($offerData['origin'])) {
                $offerData['origin'] = strtoupper(trim($offerData['origin']));
            }

            if (isset($offerData['destination'])) {
                $offerData['destination'] = strtoupper(trim($offerData['destination']));
            }

            // Synchronize parent fields when date rows are submitted.
            if (array_key_exists('dates', $validated)) {
                $offerData['airline_name'] = $effectiveLegacy['airline_name'];
                $offerData['departure_date'] = $effectiveLegacy['departure_date'];
                $offerData['fare'] = $effectiveLegacy['fare'];
                $offerData['currency'] = $effectiveLegacy['currency'];
                $offerData['total_seats'] = $effectiveLegacy['total_seats'];
                $offerData['available_seats'] = $effectiveLegacy['available_seats'];
            }

            if (array_key_exists('airline_name', $offerData)) {
                $offerData['airline_name'] = $offerData['airline_name'] !== null
                    ? trim($offerData['airline_name'])
                    : null;
            }

            if (
                array_key_exists('currency', $offerData) &&
                $offerData['currency'] !== null
            ) {
                $offerData['currency'] = strtoupper($offerData['currency']);
            }

            if (!empty($offerData)) {
                $offer->update($offerData);
            }

            foreach (($validated['dates'] ?? []) as $date) {
                $dateId = $date['id'] ?? null;

                if ($dateId) {
                    $dateData = $this->prepareDateData($date, true);

                    if (!empty($dateData)) {
                        $offer->dates()
                            ->where('id', $dateId)
                            ->update($dateData);
                    }
                } else {
                    $offer->dates()->create(
                        $this->prepareDateData($date)
                    );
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
     * Build effective date rows after applying submitted changes.
     */
    private function buildEffectiveDates(
        GroupFareOffer $offer,
        array $submittedDates
    ): array {
        $currentDates = $offer->dates->map(function ($date) {
            return [
                'id' => $date->id,
                'departure_date' => $date->departure_date?->format('Y-m-d'),
                'airline_name' => $date->airline_name,
                'flight_number' => $date->flight_number,
                'fare' => $date->fare,
                'currency' => $date->currency,
                'flight_type' => $date->flight_type,
                'connection_type' => $date->connection_type,
                'transit_hours' => $date->transit_hours,
                'transit_minutes' => $date->transit_minutes,
                'stops' => $date->stops,
                'total_seats' => $date->total_seats,
                'available_seats' => $date->available_seats,
                'is_active' => (bool) $date->is_active,
            ];
        })->values()->all();

        foreach ($submittedDates as $submitted) {
            $id = $submitted['id'] ?? null;

            if ($id) {
                foreach ($currentDates as $index => $current) {
                    if ((int) $current['id'] === (int) $id) {
                        $currentDates[$index] = array_replace(
                            $current,
                            $submitted
                        );

                        break;
                    }
                }
            } else {
                $currentDates[] = array_replace(
                    [
                        'is_active' => true,
                    ],
                    $submitted
                );
            }
        }

        return $currentDates;
    }

    /**
     * Validate all required information before publishing.
     */
    private function validatePublishableData(
        string $status,
        array $dates,
        array $legacy
    ): void {
        if ($status !== 'published') {
            return;
        }

        if (!empty($dates)) {
            $activeDates = [];

            foreach ($dates as $index => $date) {
                if (empty($date['is_active'])) {
                    continue;
                }

                $activeDates[] = $date;

                $requiredFields = [
                    'departure_date',
                    'airline_name',
                    'flight_number',
                    'fare',
                    'currency',
                    'flight_type',
                    'connection_type',
                    'total_seats',
                    'available_seats',
                ];

                foreach ($requiredFields as $field) {
                    if (
                        !array_key_exists($field, $date) ||
                        $date[$field] === null ||
                        $date[$field] === ''
                    ) {
                        throw ValidationException::withMessages([
                            "dates.$index.$field" =>
                                'Please complete this field before publishing.',
                        ]);
                    }
                }

                if ($date['available_seats'] > $date['total_seats']) {
                    throw ValidationException::withMessages([
                        "dates.$index.available_seats" =>
                            'Available seats cannot exceed total seats.',
                    ]);
                }
            }

            if (empty($activeDates)) {
                throw ValidationException::withMessages([
                    'dates' =>
                        'At least one active travel date is required before publishing.',
                ]);
            }

            return;
        }

        // Legacy single-fare publishing validation.
        $requiredFields = [
            'airline_name',
            'departure_date',
            'fare',
            'currency',
            'total_seats',
            'available_seats',
        ];

        foreach ($requiredFields as $field) {
            if (
                !array_key_exists($field, $legacy) ||
                $legacy[$field] === null ||
                $legacy[$field] === ''
            ) {
                throw ValidationException::withMessages([
                    $field =>
                        'Please complete this field before publishing.',
                ]);
            }
        }

        if ($legacy['available_seats'] > $legacy['total_seats']) {
            throw ValidationException::withMessages([
                'available_seats' =>
                    'Available seats cannot exceed total seats.',
            ]);
        }
    }

    /**
     * Validate seat capacity.
     */
    private function validateSeatCapacity(array $dates): void
    {
        foreach ($dates as $index => $date) {
            if (
                isset($date['total_seats'], $date['available_seats']) &&
                $date['available_seats'] > $date['total_seats']
            ) {
                throw ValidationException::withMessages([
                    "dates.$index.available_seats" =>
                        'Available seats cannot exceed total seats.',
                ]);
            }
        }
    }

    /**
     * Validate legacy parent seat capacity.
     */
    private function validateLegacySeatCapacity(array $legacy): void
    {
        if (
            isset($legacy['total_seats'], $legacy['available_seats']) &&
            $legacy['available_seats'] > $legacy['total_seats']
        ) {
            throw ValidationException::withMessages([
                'available_seats' =>
                    'Available seats cannot exceed total seats.',
            ]);
        }
    }

    /**
     * Get earliest departure date from date rows.
     */
    private function getEarliestDepartureDate(
        array $dates,
        ?string $fallback = null
    ): ?string {
        $departureDates = array_filter(
            array_column($dates, 'departure_date')
        );

        if (empty($departureDates)) {
            return $fallback;
        }

        sort($departureDates);

        return $departureDates[0];
    }

    /**
     * Validate return date.
     */
    private function validateReturnDate(
        ?string $returnDate,
        ?string $departureDate
    ): void {
        if (
            $returnDate &&
            $departureDate &&
            $returnDate < $departureDate
        ) {
            throw ValidationException::withMessages([
                'return_date' =>
                    'Return date cannot be before departure date.',
            ]);
        }
    }

    /**
     * Prepare date-wise data.
     */
    private function prepareDateData(
        array $date,
        bool $partial = false
    ): array {
        $fields = [
            'departure_date',
            'airline_name',
            'flight_number',
            'fare',
            'currency',
            'flight_type',
            'transit_hours',
            'transit_minutes',
            'connection_type',
            'stops',
            'total_seats',
            'available_seats',
            'is_active',
        ];

        $data = [];

        foreach ($fields as $field) {
            if (
                $partial &&
                !array_key_exists($field, $date)
            ) {
                continue;
            }

            if (array_key_exists($field, $date)) {
                $data[$field] = $date[$field];
            }
        }

        if (!$partial) {
            $data['airline_name'] = isset($date['airline_name'])
                ? trim($date['airline_name'])
                : null;

            $data['flight_number'] = isset($date['flight_number'])
                ? strtoupper(trim($date['flight_number']))
                : null;

            $data['fare'] = $date['fare'] ?? null;
            $data['currency'] = strtoupper($date['currency'] ?? 'BDT');

            $data['flight_type'] = $date['flight_type'] ?? null;

            $data['transit_hours'] = $date['transit_hours'] ?? 0;
            $data['transit_minutes'] = $date['transit_minutes'] ?? 0;

            $data['connection_type'] = $date['connection_type'] ?? null;
            $data['stops'] = $date['stops'] ?? 0;

            $data['total_seats'] = $date['total_seats'] ?? null;
            $data['available_seats'] = $date['available_seats'] ?? null;

            $data['is_active'] = $date['is_active'] ?? true;
        } else {
            if (array_key_exists('airline_name', $data)) {
                $data['airline_name'] = $data['airline_name'] !== null
                    ? trim($data['airline_name'])
                    : null;
            }

            if (array_key_exists('flight_number', $data)) {
                $data['flight_number'] = $data['flight_number'] !== null
                    ? strtoupper(trim($data['flight_number']))
                    : null;
            }

            if (
                isset($data['currency']) &&
                $data['currency'] !== null
            ) {
                $data['currency'] = strtoupper($data['currency']);
            }
        }

        return $data;
    }

    /**
     * Admin: Delete offer.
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
