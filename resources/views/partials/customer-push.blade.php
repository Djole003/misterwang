{{--
    Push obaveštenja kupcu o porudžbini (public/js/customer-push.js).
    Učitava se samo kada je podešen javni VAPID ključ (FIREBASE_VAPID_KEY); bez njega dugmad ostaju sakrivena.
--}}
@if(config('services.firebase.vapid_key'))
    <div id="mwPushConfig" hidden
         data-vapid-key="{{ config('services.firebase.vapid_key') }}"
         data-firebase='@json(config('services.firebase.web'))'
         data-token-url="{{ url('/porudzbine/__ID__/obavestenja') }}"></div>
    <script type="module" src="{{ asset('js/customer-push.js') }}?v={{ filemtime(public_path('js/customer-push.js')) }}"></script>
@endif
