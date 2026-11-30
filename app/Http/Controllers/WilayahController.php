<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

use Laravolt\Indonesia\Models\Province;
use Laravolt\Indonesia\Models\City;
use Laravolt\Indonesia\Models\District;
use Laravolt\Indonesia\Models\Village;

class WilayahController extends Controller
{
  public function getProvinsi()
  {
    $data = Province::select('code', 'name')->get();

    return response()->json($data);
  }

  public function getKabupaten($province_code)
  {
    $data = City::where('province_code', $province_code)
      ->select('code', 'name')
      ->get();

    return response()->json($data);
  }

  public function getKecamatan($city_code)
  {
    $data = District::where('city_code', $city_code)
      ->select('code', 'name')
      ->get();

    return response()->json($data);
  }

  public function getDesa($district_code)
  {
    $data = Village::where('district_code', $district_code)
      ->select('code', 'name')
      ->get();

    return response()->json($data);
  }

  /**
   * Pencarian alamat satu kotak: ketik nama desa,
   * hasil memuat rantai lengkapnya (desa, kecamatan,
   * kabupaten, provinsi) beserta kode tiap tingkat —
   * bentuk JSON mengikuti kebutuhan Select2 AJAX
   * (id + text + data tambahan per hasil).
   */
  public function cariDesa(Request $request)
  {
    $q = trim((string) $request->query('q', ''));
    if (mb_strlen($q) < 3) {
      return response()->json([]);
    }

    $data = Village::with(['district.city.province'])
      ->where('name', 'like', '%' . $q . '%')
      ->orderBy('name')
      ->limit(20)
      ->get()
      ->map(function ($v) {
        $kecamatan = $v->district;
        $kabupaten = $kecamatan?->city;
        $provinsi = $kabupaten?->province;

        return [
          'id' => $v->code,
          'text' => $v->name
            . ($kecamatan ? ', Kec. ' . $kecamatan->name : '')
            . ($kabupaten ? ', ' . $kabupaten->name : '')
            . ($provinsi ? ', ' . $provinsi->name : ''),
          'province' => $provinsi?->code,
          'regency' => $kabupaten?->code,
          'district' => $kecamatan?->code,
          'village' => $v->code,
        ];
      })
      ->values();

    return response()->json($data);
  }
}
