<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Flight;
use App\Models\WalletTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    /**
     * Agent Booking List
     */
    public function index(Request $request)
    {
        $agent = $request->user();

        if (!$agent) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated',
            ], 401);
        }

        $bookings = Booking::with([
            'flight',
            'passengers',
        ])
            ->where('agent_id', $agent->id)
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'agent_id' => $agent->id,
            'bookings' => $bookings,
        ]);
    }

    /**
     * Agent submits a booking request.
     *
     * No wallet deduction.
     * No seat deduction.
     * No PNR generation.
     * No ticket generation.
     *
     * Booking remains Pending until Admin approval.
     */
    public function store(Request $request)
    {
        $agent = $request->user();

        if (!$agent) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated',
            ], 401);
        }

        $validated = $request->validate([
            'flight_id' => 'required|integer|exists:flights,id',

            // Legacy fields retained for compatibility.
            'passenger_name' => 'nullable|string|max:255',
            'passport' => 'nullable|string|max:100',
            'nationality' => 'nullable|string|max:100',
            'date_of_birth' => 'nullable|date',
            'gender' => 'nullable|in:Male,Female,Other',

            'phone' => 'required|string|max:30',
            'email' => 'required|email|max:255',

            'journey_type' => 'nullable|in:One Way,Round Trip',
            'travel_class' => 'required|in:Economy,Business',

            'adults' => 'required|integer|min:1|max:9',
            'children' => 'nullable|integer|min:0|max:8',
            'infants' => 'nullable|integer|min:0|max:9',

            'remarks' => 'nullable|string|max:2000',

            // Individual passenger details.
            'passengers' => 'required|array|min:1|max:9',

            'passengers.*.passenger_type' =>
                'required|in:Adult,Child,Infant',

            'passengers.*.first_name' =>
                'required|string|max:255',

            'passengers.*.last_name' =>
                'required|string|max:255',

            'passengers.*.date_of_birth' =>
                'required|date',

            'passengers.*.gender' =>
                'required|in:Male,Female,Other',

            'passengers.*.nationality' =>
                'required|string|max:100',

            'passengers.*.passport_number' =>
                'required|string|max:100',

            'passengers.*.passport_expiry' =>
                'nullable|date',
        ]);

        $adults = (int) $validated['adults'];
        $children = (int) ($validated['children'] ?? 0);
        $infants = (int) ($validated['infants'] ?? 0);

        $passengers = $validated['passengers'];

        // Validate passenger counts.
        if ($infants > $adults) {
            throw ValidationException::withMessages([
                'infants' => [
                    'Infants cannot be more than adults.',
                ],
            ]);
        }

        $totalPassengers = $adults + $children + $infants;

        if ($totalPassengers > 9) {
            throw ValidationException::withMessages([
                'passengers' => [
                    'Maximum 9 passengers are allowed per booking.',
                ],
            ]);
        }

        if (count($passengers) !== $totalPassengers) {
            throw ValidationException::withMessages([
                'passengers' => [
                    'Passenger details count does not match the passenger counts.',
                ],
            ]);
        }

        // Ensure passenger types match the selected counts.
        $passengerTypes = array_count_values(
            array_column($passengers, 'passenger_type')
        );

        if (
            ($passengerTypes['Adult'] ?? 0) !== $adults ||
            ($passengerTypes['Child'] ?? 0) !== $children ||
            ($passengerTypes['Infant'] ?? 0) !== $infants
        ) {
            throw ValidationException::withMessages([
                'passengers' => [
                    'Adult, Child and Infant passenger details do not match the selected counts.',
                ],
            ]);
        }

        // First passenger is also stored in legacy booking columns.
        $firstPassenger = $passengers[0];

        $booking = DB::transaction(function () use (
            $validated,
            $agent,
            $adults,
            $children,
            $infants,
            $passengers,
            $firstPassenger
        ) {
            // Lock selected flight.
            $flight = Flight::where(
                'id',
                $validated['flight_id']
            )
                ->lockForUpdate()
                ->firstOrFail();

            // Check flight status.
            if (!$flight->status) {
                throw ValidationException::withMessages([
                    'flight_id' => [
                        'This flight is inactive and cannot be booked.',
                    ],
                ]);
            }

            // Adults and children require seats.
            // Infants do not require separate seats.
            $requiredSeats = $adults + $children;

            if ((int) $flight->available_seats < $requiredSeats) {
                throw ValidationException::withMessages([
                    'flight_id' => [
                        'Not enough seats available for this booking request.',
                    ],
                ]);
            }

            // Check current fare.
            $fare = $validated['travel_class'] === 'Business'
                ? (float) $flight->business_fare
                : (float) $flight->economy_fare;

            if ($fare <= 0) {
                throw ValidationException::withMessages([
                    'travel_class' => [
                        'The selected travel class is not available.',
                    ],
                ]);
            }

            // Adult and child fare are equal.
            // Infant fare is not charged here.
            $chargeablePassengers = $adults + $children;

            $total = round(
                $fare * $chargeablePassengers,
                2
            );

            // Create Pending booking.
            // PNR and ticket number are generated later by Admin.
            $booking = Booking::create([
                'agent_id' => $agent->id,
                'flight_id' => $flight->id,

                'pnr' => null,

                'passenger_name' =>
                    trim(
                        $firstPassenger['first_name'] . ' ' .
                        $firstPassenger['last_name']
                    ),

                'passport' => $firstPassenger['passport_number'],
                'nationality' => $firstPassenger['nationality'],
                'date_of_birth' => $firstPassenger['date_of_birth'],
                'gender' => $firstPassenger['gender'],

                'phone' => $validated['phone'],
                'email' => $validated['email'],

                'journey_type' =>
                    $validated['journey_type'] ?? 'One Way',

                'travel_class' => $validated['travel_class'],

                'adults' => $adults,
                'children' => $children,
                'infants' => $infants,

                'total_amount' => $total,

                'ticket_number' => null,

                'payment_status' => 'Pending',
                'booking_status' => 'Pending',

                'remarks' => $validated['remarks'] ?? null,
            ]);

            // Save every passenger separately.
            $passengerRecords = [];

            foreach ($passengers as $index => $passenger) {
                $passengerRecords[] = [
                    'position' => $index + 1,
                    'passenger_type' => $passenger['passenger_type'],
                    'first_name' => trim($passenger['first_name']),
                    'last_name' => trim($passenger['last_name']),
                    'date_of_birth' => $passenger['date_of_birth'],
                    'gender' => $passenger['gender'],
                    'nationality' => trim($passenger['nationality']),
                    'passport_number' => trim(
                        $passenger['passport_number']
                    ),
                    'passport_expiry' =>
                        $passenger['passport_expiry'] ?? null,
                ];
            }

            $booking->passengers()->createMany($passengerRecords);

            return $booking;
        });

        return response()->json([
            'success' => true,
            'message' => 'Booking request submitted. Waiting for Admin approval.',
            'booking' => $booking->load([
                'flight',
                'passengers',
            ]),
            'booking_status' => 'Pending',
            'payment_status' => 'Pending',
            'wallet_deducted' => false,
            'seats_deducted' => false,
        ], 201);
    }

    /**
     * Show Agent's own booking.
     */
    public function show(Request $request, $id)
    {
        $agent = $request->user();

        if (!$agent) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated',
            ], 401);
        }

        $booking = Booking::with([
            'flight',
            'passengers',
        ])
            ->where('agent_id', $agent->id)
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'booking' => $booking,
        ]);
    }

    /**
     * Agent cancellation.
     *
     * Pending request: cancel only.
     * Confirmed booking: refund and return seats.
     */
    public function cancel(Request $request, $id)
    {
        $agent = $request->user();

        if (!$agent) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated',
            ], 401);
        }

        $result = DB::transaction(function () use ($agent, $id) {

            $booking = Booking::where('agent_id', $agent->id)
                ->where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array(
                $booking->booking_status,
                ['Cancelled', 'Rejected']
            )) {
                throw ValidationException::withMessages([
                    'booking' => [
                        'This booking is already closed.',
                    ],
                ]);
            }

            // Pending request: cancel only.
            // No refund and no seat changes.
            if ($booking->booking_status === 'Pending') {
                $booking->booking_status = 'Cancelled';
                $booking->save();

                return [
                    'booking' => $booking,
                    'wallet_balance' => (float) $agent->fresh()->wallet,
                    'message' => 'Pending booking request cancelled.',
                ];
            }

            if ($booking->booking_status !== 'Confirmed') {
                throw ValidationException::withMessages([
                    'booking' => [
                        'This booking cannot be cancelled.',
                    ],
                ]);
            }

            // Lock Agent wallet.
            $lockedAgent = $agent->newQuery()
                ->where('id', $agent->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Lock Flight.
            $flight = Flight::where('id', $booking->flight_id)
                ->lockForUpdate()
                ->firstOrFail();

            // Refund confirmed booking.
            $lockedAgent->wallet = round(
                (float) $lockedAgent->wallet
                    + (float) $booking->total_amount,
                2
            );

            $lockedAgent->save();

            WalletTransaction::create([
                'agent_id' => $lockedAgent->id,
                'type' => 'Credit',
                'amount' => $booking->total_amount,
                'balance_after' => $lockedAgent->wallet,
                'reference' => 'REFUND-' . $booking->id,
                'remarks' => 'Booking Cancel Refund - PNR ' .
                    ($booking->pnr ?? 'Not Generated'),
            ]);

            // Return seats for adults and children.
            // Infants are not counted as separate seats.
            $seatsToReturn =
                (int) $booking->adults
                + (int) $booking->children;

            $flight->available_seats =
                (int) $flight->available_seats + $seatsToReturn;

            $flight->save();

            $booking->booking_status = 'Cancelled';
            $booking->payment_status = 'Refunded';
            $booking->save();

            return [
                'booking' => $booking,
                'wallet_balance' => (float) $lockedAgent->wallet,
                'message' => 'Confirmed booking cancelled and wallet refunded.',
            ];
        });

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'wallet_balance' => $result['wallet_balance'],
            'booking' => $result['booking']->load([
                'flight',
                'passengers',
            ]),
        ]);
    }

    /**
     * Agent invoice.
     */
    public function invoice(Request $request, $id)
    {
        $agent = $request->user();

        if (!$agent) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated',
            ], 401);
        }

        $booking = Booking::with([
            'flight',
            'passengers',
        ])
            ->where('agent_id', $agent->id)
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'booking' => $booking,
        ]);
    }
}
