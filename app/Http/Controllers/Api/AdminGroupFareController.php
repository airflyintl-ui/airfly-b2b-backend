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
     * Admin: List all Group Fare Offers.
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
     * Admin: Create a new offer.
     *
     * Supports:
     * 1. Legacy single-fare offers.
     * 2. Multiple date-wise offers.
     * 3. Incomplete draft offers.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'origin' => 'required|string|max:10',
            'destination' => 'required|string|max:10',

            'notice_text' => 'nullable|string',
            'description' => 'nullable|string',
            'terms_conditions' => 'nullable|string',

            // Legacy single-fare support.
            'airline_name' => 'required_without:dates|nullable|string|max:255',
            'departure_date' => 'required_without:dates|date',
            'fare' => 'required_without:dates|nullable|numeric|min:0',
            'currency' => 'required_without:dates|string|max:10',
            'total_seats' => 'required_without:dates|integer|min:0',
            'available_seats' => 'required_without:dates|integer|min:0',

            'return_date' => 'nullable|date',

            'status' => [
                'sometimes',
                Rule::in(['draft', 'published', 'unpublished']),
            ],

            // Date-wise entries.
            'dates' => 'sometimes|required|array|min:1',
            'dates.*.departure_date' => 'required_with:dates|date',

            // Optional in drafts.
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

        $firstDate = $dates[0] ?? [];

        $departureDate = $firstDate['departure_date']
            ?? $validated['departure_date']
            ?? null;

        $this->validateReturnDate(
            $validated['return_date'] ?? null,
            $departureDate
        );

        // Incomplete offers can only be saved as drafts.
        $this->validatePublishableData(
            $status,
            $dates,
            $validated
        );

        $offer = DB::transaction(function () use (
            $validated,
            $dates,
            $status
        ) {
            $firstDate = $dates[0] ?? [];

            $offer = GroupFareOffer::create([
                'origin' => strtoupper(trim($validated['origin'])),
                'destination' => strtoupper(trim($validated['destination'])),

                'notice_text' => $validated['notice_text'] ?? null,
                'description' => $validated['description'] ?? null,
                'terms_conditions' => $validated['terms_conditions'] ?? null,

                'return_date' => $validated['return_date'] ?? null,
                'status' => $status,

                'airline_name' => $firstDate['airline_name']
                    ?? $validated['airline_name']
                    ?? null,

                'departure_date' => $firstDate['departure_date']
                    ?? $validated['departure_date']
                    ?? null,

                'fare' => $firstDate['fare']
                    ?? $validated['fare']
                    ?? null,

                'currency' => $firstDate['currency']
                    ?? $validated['currency']
                    ?? 'BDT',

                // Parent inventory columns remain non-nullable.
                'total_seats' => $firstDate['total_seats']
                    ?? $validated['total_seats']
                    ?? 0,

                'available_seats' => $firstDate['available_seats']
                    ?? $validated['available_seats']
                    ?? 0,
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
     * Admin: Update an existing offer.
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
            'departure_date' => 'sometimes|required|date',
            'fare' => 'sometimes|nullable|numeric|min:0',
            'currency' => 'sometimes|required|string|max:10',
            'total_seats' => 'sometimes|required|integer|min:0',
            'available_seats' => 'sometimes|required|integer|min:0',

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

        // Verify that submitted date IDs belong to this offer.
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

        // Build the complete resulting date list.
        $effectiveDates = $this->buildEffectiveDates(
            $offer,
            $dates
        );

        $this->validateSeatCapacity($effectiveDates);

        // Determine the earliest date for return-date validation.
        $departureDate = $effectiveDates[0]['departure_date']
            ?? $validated['departure_date']
            ?? $this->formatDate($offer->departure_date);

        $returnDate = array_key_exists('return_date', $validated)
            ? $validated['return_date']
            : $this->formatDate($offer->return_date);

        $this->validateReturnDate($returnDate, $departureDate);

        // Calculate the effective legacy fields.
        $effectiveLegacy = [
            'airline_name' => $validated['airline_name']
                ?? $offer->airline_name,

            'departure_date' => $validated['departure_date']
                ?? $this->formatDate($offer->departure_date),

            'fare' => array_key_exists('fare', $validated)
                ? $validated['fare']
                : $offer->fare,

            'currency' => $validated['currency']
                ?? $offer->currency,

            'total_seats' => $validated['total_seats']
                ?? $offer->total_seats,

            'available_seats' => $validated['available_seats']
                ?? $offer->available_seats,
        ];

        // If date-wise rows exist, use the earliest row as parent data.
        if (!empty($effectiveDates)) {
            $firstDate = $effectiveDates[0];

            $effectiveLegacy = [
                'airline_name' => $firstDate['airline_name'] ?? null,
                'departure_date' => $firstDate['departure_date'] ?? null,
                'fare' => $firstDate['fare'] ?? null,
                'currency' => $firstDate['currency'] ?? 'BDT',
                'total_seats' => $firstDate['total_seats'] ?? 0,
                'available_seats' => $firstDate['available_seats'] ?? 0,
            ];
        }

        $targetStatus = $validated['status'] ?? $offer->status;

        // Check the complete resulting offer before publishing.
        $this->validatePublishableData(
            $targetStatus,
            $effectiveDates,
            $effectiveLegacy
        );

        DB::transaction(function () use (
            $offer,
            $validated,
            $effectiveDates
        ) {
            $offerData = collect($validated)
                ->except('dates')
                ->all();

            if (isset($offerData['origin'])) {
                $offerData['origin'] = strtoupper(
                    trim($offerData['origin'])
                );
            }

            if (isset($offerData['destination'])) {
                $offerData['destination'] = strtoupper(
                    trim($offerData['destination'])
                );
            }

            if (
                array_key_exists('airline_name', $offerData) &&
                $offerData['airline_name'] !== null
            ) {
                $offerData['airline_name'] = trim(
                    $offerData['airline_name']
                );
            }

            // Save submitted date rows without deleting omitted rows.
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

            /*
             * Synchronize parent data from the effective earliest
             * date row. This avoids replacing saved information
             * with null or zero during partial edits.
             */
            if (!empty($effectiveDates)) {
                $firstDate = $effectiveDates[0];

                $offerData['airline_name'] =
                    $firstDate['airline_name'] ?? null;

                $offerData['departure_date'] =
                    $firstDate['departure_date'] ?? null;

                $offerData['fare'] =
                    $firstDate['fare'] ?? null;

                $offerData['currency'] =
                    $firstDate['currency'] ?? 'BDT';

                $offerData['total_seats'] =
                    $firstDate['total_seats'] ?? 0;

                $offerData['available_seats'] =
                    $firstDate['available_seats'] ?? 0;
            }

            if (!empty($offerData)) {
                $offer->update($offerData);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Group Fare Offer Updated Successfully',
            'offer' => $offer->fresh()->load('dates'),
        ]);
    }

    /**
     * Build the complete resulting date rows after applying changes.
     */
    private function buildEffectiveDates(
        GroupFareOffer $offer,
        array $submittedDates
    ): array {
        $currentDates = $offer->dates->map(function ($date) {
            return [
                'id' => $date->id,
                'departure_date' => $this->formatDate(
                    $date->departure_date
                ),
                'airline_name' => $date->airline_name,
                'flight_number' => $date->flight_number,
                'fare' => $date->fare,
                'currency' => $date->currency,
                'flight_type' => $date->flight_type,
                'connection_type' => $date->connection_type,
                'total_seats' => $date->total_seats,
                'available_seats' => $date->available_seats,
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
                $currentDates[] = $submitted;
            }
        }

        // Keep the parent offer synchronized with the earliest date.
        usort($currentDates, function ($a, $b) {
            return strcmp(
                $a['departure_date'] ?? '',
                $b['departure_date'] ?? ''
            );
        });

        return $currentDates;
    }

    /**
     * Prevent incomplete offers from being published.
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

            foreach ($dates as $index => $date) {
                foreach ($requiredFields as $field) {
                    if (
                        !array_key_exists($field, $date) ||
                        $date[$field] === null ||
                        $date[$field] === ''
                    ) {
                        throw ValidationException::withMessages([
                            "dates.$index.$field" =>
                                'Please complete this field before publishing the offer.',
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

            return;
        }

        // Legacy single-fare offer validation.
        $requiredLegacyFields = [
            'airline_name',
            'departure_date',
            'fare',
            'currency',
            'total_seats',
            'available_seats',
        ];

        foreach ($requiredLegacyFields as $field) {
            if (
                !array_key_exists($field, $legacy) ||
                $legacy[$field] === null ||
                $legacy[$field] === ''
            ) {
                throw ValidationException::withMessages([
                    $field =>
                        'Please complete this field before publishing the offer.',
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
     *
     * Missing inventory is allowed in drafts.
     * Capacity is checked whenever both values are available.
     */
    private function validateSeatCapacity(array $dates): void
    {
        foreach ($dates as $index => $date) {
            $total = $date['total_seats'] ?? null;
            $available = $date['available_seats'] ?? null;

            if (
                $total !== null &&
                $total !== '' &&
                $available !== null &&
                $available !== '' &&
                $available > $total
            ) {
                throw ValidationException::withMessages([
                    "dates.$index.available_seats" =>
                        'Available seats cannot exceed total seats.',
                ]);
            }
        }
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
     * Safely format a date value.
     */
    private function formatDate($value): ?string
    {
        if (!$value) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return date('Y-m-d', strtotime((string) $value));
    }

    /**
     * Prepare date-wise data.
     *
     * New draft rows can have incomplete optional fields.
     * Existing rows update only the fields submitted.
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
            if ($partial && !array_key_exists($field, $date)) {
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
