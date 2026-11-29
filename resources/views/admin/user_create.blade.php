@extends(auth()->user()->isSuperAdmin() ? 'templates.superadmin' : 'templates.admin')

@section('CSSown')
<link rel="stylesheet" href="{{ asset('css/admin/user_create.css') }}">
@endsection

@section('content')

<div class="page-top">
    <div class="page-title-group">
        <h1>Create User</h1>
        <p>Create an account and assign the appropriate access role.</p>
    </div>
    <a class="btn-secondary" href="{{ route(auth()->user()->isSuperAdmin() ? 'superadmin.users' : 'admin.users') }}" data-ui-action="secondary">Back to users</a>
</div>

@if(session('success'))
    <p style="color:green">{{ session('success') }}</p>
@endif

@if($errors->any())
    <div class="settings-feedback settings-feedback-error" role="alert"><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
@endif
<form method="POST" action="{{ route(auth()->user()->isSuperAdmin() ? 'superadmin.users.store' : 'admin.users.store') }}" class="form-container">
    @csrf

    <div class="form-grid">

        <div class="form-group">
            <label for="new-user-name">Full name</label>
            <input id="new-user-name" type="text" name="name" value="{{ old('name') }}" maxlength="255" required>
        </div>

        <div class="form-group">
            <label for="new-user-email">Email address</label>
            <input id="new-user-email" type="email" name="email" value="{{ old('email') }}" maxlength="255" required>
        </div>

        <div class="form-group">
            <label for="new-user-username">Username <small>(optional)</small></label>
            <input id="new-user-username" type="text" name="username" value="{{ old('username') }}" maxlength="50" pattern="[A-Za-z0-9._-]+" autocomplete="off">
        </div>

        <div class="form-group">
            <label for="new-user-role">Role</label>
            <select id="new-user-role" name="role" required>
                @foreach(auth()->user()->isSuperAdmin() ? ['superadmin' => 'Super Admin', 'admin' => 'Administrator', 'bhw' => 'Barangay Health Worker', 'citizen' => 'Citizen'] : ['admin' => 'Administrator', 'bhw' => 'Barangay Health Worker', 'citizen' => 'Citizen'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('role', 'bhw') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <p class="sa-status-note">A temporary password will be generated. The user must change it at their next sign-in.</p>
        <button type="submit" data-ui-action="primary">Create User</button>

    </div>
</form>

@endsection
