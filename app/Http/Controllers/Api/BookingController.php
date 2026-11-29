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

        $bookings = Booking::with('flight')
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
            'passenger_name' => 'required|string|max:255',
            'passport' => 'required|string|max:100',
            'nationality' => 'nullable|string|max:100',
            'date_of_birth' => 'nullable|date',
            'gender' => 'nullable|in:Male,Female,Other',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:255',
            'journey_type' => 'nullable|in:One Way,Round Trip',
            'travel_class' => 'required|in:Economy,Business',
            'adults' => 'required|integer|min:1|max:9',
            'children' => 'nullable|integer|min:0|max:8',
            'infants' => 'nullable|integer|min:0|max:9',
            'remarks' => 'nullable|string|max:2000',
        ]);

        $adults = (int) $validated['adults'];
        $children = (int) ($validated['children'] ?? 0);
        $infants = (int) ($validated['infants'] ?? 0);

        if ($infants > $adults) {
            throw ValidationException::withMessages([
                'infants' => [
                    'Infants cannot be more than adults.',
                ],
            ]);
        }

        if (($adults + $children + $infants) > 9) {
            throw ValidationException::withMessages([
                'passengers' => [
                    'Maximum 9 passengers are allowed per booking.',
                ],
            ]);
        }

        $booking = DB::transaction(function () use (
            $validated,
            $agent,
            $adults,
            $children,
            $infants
        ) {
            // Only existing local Admin-managed flights are accepted.
            $flight = Flight::where('id', $validated['flight_id'])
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

            // Check available seats without deducting them.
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

            // Adult and child fare are equal because
            // the current Flight table has no separate child fare.
            // Infant fare is not charged here.
            $chargeablePassengers = $adults + $children;

            $total = round(
                $fare * $chargeablePassengers,
                2
            );

            // Create Pending request only.
            // No wallet deduction.
            // No seat deduction.
            // No PNR generation.
            // No ticket generation.
            return Booking::create([
                'agent_id' => $agent->id,
                'flight_id' => $flight->id,

                'pnr' => null,

                'passenger_name' => $validated['passenger_name'],
                'passport' => $validated['passport'],
                'nationality' => $validated['nationality'] ?? null,
                'date_of_birth' => $validated['date_of_birth'] ?? null,
                'gender' => $validated['gender'] ?? null,

                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,

                'journey_type' => $validated['journey_type'] ?? 'One Way',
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
        });

        return response()->json([
            'success' => true,
            'message' => 'Booking request submitted. Waiting for Admin approval.',
            'booking' => $booking->load('flight'),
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

        $booking = Booking::with('flight')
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
                'remarks' => 'Booking Cancel Refund - PNR ' . $booking->pnr,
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
            'booking' => $result['booking']->load('flight'),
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

        $booking = Booking::with('flight')
            ->where('agent_id', $agent->id)
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'booking' => $booking,
        ]);
    }
}
