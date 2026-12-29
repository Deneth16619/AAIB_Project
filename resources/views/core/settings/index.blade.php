@extends('layouts.app')

@section('title', 'Settings')

@section('content')
    <section class="card max-w-xl">
        <form method="POST" action="{{ route('core.settings.update') }}">
            @csrf
            @method('PUT')
            @include('core.partials.input', ['name' => 'organization_name', 'label' => 'Organization name', 'value' => $settings['organization_name'], 'required' => true, 'attributes' => ['maxlength' => 40], 'hint' => 'Shown in the menu and on the login page.'])
            @include('core.partials.input', ['name' => 'contact_email', 'label' => 'Contact email', 'value' => $settings['contact_email'], 'type' => 'email', 'attributes' => ['maxlength' => 255], 'hint' => 'Contact details are shown on the login page.'])
            @include('core.partials.input', ['name' => 'contact_phone', 'label' => 'Contact phone', 'value' => $settings['contact_phone'], 'type' => 'tel', 'attributes' => ['maxlength' => 30]])
            @include('core.partials.textarea', ['name' => 'contact_address', 'label' => 'Address', 'value' => $settings['contact_address']])
            @include('core.partials.select', ['name' => 'date_format', 'label' => 'Date format', 'options' => $dateFormats, 'value' => $settings['date_format'], 'required' => true])
            @include('core.partials.select', ['name' => 'registration_open', 'label' => 'New people can create an account', 'options' => ['1' => 'Yes, an administrator approves them', '0' => 'No'], 'value' => $settings['registration_open'], 'required' => true])
            <button class="btn btn-primary mt-6" type="submit">Save settings</button>
        </form>
    </section>
@endsection
