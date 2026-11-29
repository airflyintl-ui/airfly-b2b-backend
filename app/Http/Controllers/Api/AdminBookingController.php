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
        $query = Booking::with(['agent', 'flight'])->latest();

        if ($request->filled('status')) {
            $request->validate([
                'status' => 'in:Pending,Confirmed,Rejected,Cancelled',
            ]);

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
     * Wallet and seats are deducted only here.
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

            $seatsRequired = (int) $booking->adults;

            if ($flight->available_seats < $seatsRequired) {
                throw ValidationException::withMessages([
                    'seats' => [
                        'Not enough seats available to approve this booking.',
                    ],
                ]);
            }

            $fare = $booking->travel_class === 'Business'
                ? (float) $flight->business_fare
                : (float) $flight->economy_fare;

            if ($fare <= 0) {
                throw ValidationException::withMessages([
                    'fare' => [
                        'The selected travel class is not available.',
                    ],
                ]);
            }

            $total = round($fare * (int) $booking->adults, 2);

            if ((float) $agent->wallet < $total) {
                throw ValidationException::withMessages([
                    'wallet' => [
                        'Agent has insufficient wallet balance.',
                    ],
                ]);
            }

            // Generate unique PNR only after approval.
            do {
                $pnr = strtoupper(Str::random(6));
            } while (Booking::where('pnr', $pnr)->exists());

            // Generate ticket reference only after approval.
            $ticketNumber = '997-' . random_int(
                1000000000,
                9999999999
            );

            // Deduct wallet.
            $agent->wallet = (float) $agent->wallet - $total;
            $agent->save();

            // Deduct seats.
            $flight->available_seats -= $seatsRequired;
            $flight->save();

            // Finalize booking.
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
     * No wallet or seat changes.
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

            if (!empty($validated['remarks'])) {
                $booking->remarks = $validated['remarks'];
            }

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
