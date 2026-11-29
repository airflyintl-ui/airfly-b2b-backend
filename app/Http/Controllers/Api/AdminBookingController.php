<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Flight;
use App\Models\WalletTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminBookingController extends Controller
{
    /**
     * List all bookings.
     * Optional filter: ?status=Pending
     */
    public function index(Request $request)
    {
        $request->validate([
            'status' => 'nullable|in:Pending,Confirmed,Rejected,Cancelled',
        ]);

        $query = Booking::with(['agent', 'flight'])->latest();

        if ($request->filled('status')) {
            $query->where('booking_status', $request->status);
        }

        return response()->json([
            'success' => true,
            'bookings' => $query->get(),
        ]);
    }

    /**
     * Show one booking.
     */
    public function show($id)
    {
        $booking = Booking::with(['agent', 'flight'])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'booking' => $booking,
        ]);
    }

    /**
     * Admin approves a Pending booking.
     * Wallet deduction, seat deduction, PNR and ticket
     * generation happen only after approval.
     */
    public function approve($id)
    {
        $booking = DB::transaction(function () use ($id) {

            $booking = Booking::where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($booking->booking_status !== 'Pending') {
                throw ValidationException::withMessages([
                    'booking' => [
                        'Only Pending bookings can be approved.',
                    ],
                ]);
            }

            $agent = $booking->agent()
                ->lockForUpdate()
                ->firstOrFail();

            $flight = Flight::where('id', $booking->flight_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$flight->status) {
                throw ValidationException::withMessages([
                    'flight' => [
                        'This flight is inactive. Booking cannot be approved.',
                    ],
                ]);
            }

            $adults = max(0, (int) $booking->adults);
            $children = max(0, (int) $booking->children);
            $infants = max(0, (int) $booking->infants);

            if ($adults < 1 || $infants > $adults) {
                throw ValidationException::withMessages([
                    'passengers' => [
                        'Invalid passenger count.',
                    ],
                ]);
            }

            // Adults and children require seats.
            // Infants are not included in seat count.
            $seatsRequired = $adults + $children;

            if ((int) $flight->available_seats < $seatsRequired) {
                throw ValidationException::withMessages([
                    'seats' => [
                        'Not enough seats available to approve this booking.',
                    ],
                ]);
            }

            $travelClass = strtolower(trim(
                (string) $booking->travel_class
            ));

            if ($travelClass === 'business') {
                $fare = (float) $flight->business_fare;
            } elseif ($travelClass === 'economy') {
                $fare = (float) $flight->economy_fare;
            } else {
                throw ValidationException::withMessages([
                    'travel_class' => [
                        'Invalid travel class.',
                    ],
                ]);
            }

            if ($fare <= 0) {
                throw ValidationException::withMessages([
                    'fare' => [
                        'The selected travel class is not available.',
                    ],
                ]);
            }

            // Adult and child fare are equal because
            // the current Flight table has no separate child fare.
            // Infant fare is not charged here.
            $chargeablePassengers = $adults + $children;
            $total = round($fare * $chargeablePassengers, 2);

            if ((float) $agent->wallet < $total) {
                throw ValidationException::withMessages([
                    'wallet' => [
                        'Agent has insufficient wallet balance.',
                    ],
                ]);
            }

            // Generate unique PNR.
            do {
                $pnr = strtoupper(Str::random(6));
            } while (
                Booking::where('pnr', $pnr)->exists()
            );

            // Generate unique ticket number.
            do {
                $ticketNumber = '997-' . random_int(
                    1000000000,
                    9999999999
                );
            } while (
                Booking::where('ticket_number', $ticketNumber)->exists()
            );

            // Deduct wallet.
            $agent->wallet = round(
                (float) $agent->wallet - $total,
                2
            );
            $agent->save();

            // Deduct seats.
            $flight->available_seats =
                (int) $flight->available_seats - $seatsRequired;
            $flight->save();

            // Confirm booking.
            $booking->pnr = $pnr;
            $booking->ticket_number = $ticketNumber;
            $booking->total_amount = $total;
            $booking->payment_status = 'Paid';
            $booking->booking_status = 'Confirmed';
            $booking->save();

            // Record wallet transaction.
            WalletTransaction::create([
                'agent_id' => $agent->id,
                'type' => 'Debit',
                'amount' => $total,
                'balance_after' => $agent->wallet,
                'reference' => 'BOOK-' . $booking->id,
                'remarks' => 'Admin Approved Flight Booking - PNR ' . $pnr,
            ]);

            return $booking->load(['agent', 'flight']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Booking approved and confirmed successfully.',
            'booking' => $booking,
        ]);
    }

    /**
     * Admin rejects a Pending booking.
     * No wallet or seat deduction.
     */
    public function reject(Request $request, $id)
    {
        $validated = $request->validate([
            'remarks' => 'nullable|string|max:2000',
        ]);

        $booking = DB::transaction(function () use ($id, $validated) {

            $booking = Booking::where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($booking->booking_status !== 'Pending') {
                throw ValidationException::withMessages([
                    'booking' => [
                        'Only Pending bookings can be rejected.',
                    ],
                ]);
            }

            $booking->booking_status = 'Rejected';
            $booking->remarks = $validated['remarks'] ?? null;
            $booking->save();

            return $booking->load(['agent', 'flight']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Booking request rejected successfully.',
            'booking' => $booking,
        ]);
    }
}
