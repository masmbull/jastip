<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\ShippingEstimator;
use Illuminate\Http\Request;

class TrackingController extends Controller
{
    /**
     * Halaman lacak resi milik sendiri.
     *
     * Untuk pesanan yang dibuat di website ini, status diambil dari database
     * (tanpa aggregator). Nomor resi yang tidak terdaftar tetap bisa diarahkan
     * ke halaman resmi kurir, bukan situs pihak ketiga.
     */
    public function index(Request $request, ShippingEstimator $estimator)
    {
        $resi = trim((string) $request->query('resi', ''));
        $courierCode = trim((string) $request->query('courier', ''));

        if ($courierCode === '' && $resi !== '') {
            $courierCode = (string) ($estimator->detectCourier($resi) ?? '');
        }

        $courier = $courierCode !== '' ? $estimator->courier($courierCode) : null;

        $order = null;
        if ($resi !== '') {
            $order = Order::query()
                ->where('resi', $resi)
                ->orWhere('order_number', $resi)
                ->latest('id')
                ->first();
        }

        // Pesanan kita menyimpan nama/kode kurir; pakai itu kalau pengguna
        // tidak memilih ekspedisi dan awalan resi tidak dikenali.
        if ($order && $courier === null && filled($order->courier)) {
            $needle = mb_strtolower((string) $order->courier);
            $match = collect($estimator->couriers())->first(fn (array $c) => mb_strtolower($c['code']) === $needle
                || str_contains(mb_strtolower($c['name']), $needle));

            if ($match) {
                $courier = $match;
                $courierCode = $match['code'];
            }
        }

        return view('frontend.pages.tracking', [
            'resi' => $resi,
            'courier' => $courier,
            'order' => $order,
            'couriers' => $estimator->couriers(),
            'courierCode' => $courierCode,
        ]);
    }
}
