@extends('admin.layouts.admin')

@section('title', 'Korisnici')
@section('header-title', 'Korisnici')

@section('content')
<div class="mwa-panel">
    <div class="mwa-panel__head">
        <h2 class="mwa-panel__title"><i class="bi bi-people"></i> Svi korisnici</h2>
        <span class="text-muted small">Admin lokala mora imati dodeljen lokal.</span>
    </div>

    <div class="table-responsive">
        <table class="mwa-table">
            <thead>
                <tr>
                    <th>Ime</th>
                    <th>Email</th>
                    <th>Status</th>
                    <th>Uloga i lokal</th>
                    <th class="text-end">Nalog</th>
                </tr>
            </thead>
            <tbody>
                @foreach($users as $user)
                    <tr>
                        <td class="fw-semibold">{{ $user->name }}</td>
                        <td>{{ $user->email }}</td>
                        <td>
                            @if($user->active)
                                <span class="mwa-badge is-done">Aktivan</span>
                            @else
                                <span class="mwa-badge is-cancelled">Deaktiviran</span>
                            @endif
                        </td>
                        <td>
                            <form action="{{ route('admin.users.updateRole', $user->id) }}" method="POST"
                                  class="d-flex flex-wrap gap-2 align-items-center" data-role-form>
                                @csrf
                                <select name="role" class="form-select form-select-sm" style="width:auto;" required data-role-select>
                                    <option value="user" @selected($user->role === 'user')>Kupac</option>
                                    <option value="admin" @selected($user->role === 'admin')>Admin lokala</option>
                                    <option value="editor" @selected($user->role === 'editor')>Editor (centralni)</option>
                                </select>
                                <select name="restaurant_id" class="form-select form-select-sm" style="width:auto;" data-restaurant-select
                                        @if($user->role !== 'admin') hidden @endif>
                                    <option value="">Izaberite lokal</option>
                                    @foreach($restaurants as $restaurant)
                                        <option value="{{ $restaurant->id }}" @selected((int) $user->restaurant_id === $restaurant->id)>{{ $restaurant->name }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-primary btn-sm">Sačuvaj</button>
                            </form>
                        </td>
                        <td class="text-end">
                            @if($user->id !== auth()->id())
                                <form method="POST" action="{{ route('admin.users.toggleActive', $user->id) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm {{ $user->active ? 'btn-outline-danger' : 'btn-outline-success' }}">
                                        {{ $user->active ? 'Deaktiviraj' : 'Aktiviraj' }}
                                    </button>
                                </form>
                            @else
                                <span class="text-muted small">Vaš nalog</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection

@section('scripts')
<script>
// Izbor lokala se prikazuje samo za ulogu "Admin lokala" (obavezno polje proverava i server)
document.querySelectorAll('[data-role-form]').forEach(form => {
    const role = form.querySelector('[data-role-select]');
    const restaurant = form.querySelector('[data-restaurant-select]');
    const sync = () => {
        restaurant.hidden = role.value !== 'admin';
        restaurant.required = role.value === 'admin';
    };
    role.addEventListener('change', sync);
    sync();
});
</script>
@endsection
