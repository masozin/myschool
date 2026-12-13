{{-- Logo aplikasi: logo MySchool minimalis yang warnanya mengikuti
     tema (lihat _partials/logo-myschool). Partial ini dipertahankan
     karena dipanggil di login, sidebar, navbar, dan footer. --}}
@include('_partials.logo-myschool', ['ukuran' => $width ?? 34])
