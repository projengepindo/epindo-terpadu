@extends('layouts.app')

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-md-12">
            <div class="card card-outline {{ $customer ? 'card-warning' : 'card-primary' }}">
                <div class="card-header">
                    <h3 class="card-title">
                        @if($customer)
                            Edit Customer: {{ $customer->cus_name }}
                        @else
                            Tambah Customer Baru
                        @endif
                    </h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ $customer ? route('marketing.customer.update', $customer->cus_id) : route('marketing.customer.store') }}">
                        @csrf
                        @if($customer)
                            @method('PUT')
                        @endif

                        <div class="form-group row">
                            <label class="col-sm-2 col-form-label required">Kode Customer</label>
                            <div class="col-sm-10">
                                <input type="text" name="cus_code"
                                       class="form-control @error('cus_code') is-invalid @enderror"
                                       value="{{ old('cus_code', $customer?->cus_code) }}"
                                       maxlength="10" required>
                                @error('cus_code')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror>
                            </div>
                        </div>

                        <div class="form-group row">
                            <label class="col-sm-2 col-form-label required">Nama Customer</label>
                            <div class="col-sm-10">
                                <input type="text" name="cus_name"
                                       class="form-control @error('cus_name') is-invalid @enderror"
                                       value="{{ old('cus_name', $customer?->cus_name) }}"
                                       maxlength="60" required>
                                @error('cus_name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror>
                            </div>
                        </div>

                        <div class="form-group row">
                            <label class="col-sm-2 col-form-label required">Contact Person</label>
                            <div class="col-sm-10">
                                <input type="text" name="contactperson"
                                       class="form-control @error('contactperson') is-invalid @enderror"
                                       value="{{ old('contactperson', $customer?->contactperson) }}"
                                       maxlength="60" required>
                                @error('contactperson')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror>
                            </div>
                        </div>

                        <div class="form-group row">
                            <label class="col-sm-2 col-form-label required">Telepon</label>
                            <div class="col-sm-10">
                                <input type="text" name="phone1"
                                       class="form-control @error('phone1') is-invalid @enderror"
                                       value="{{ old('phone1', $customer?->phone1) }}"
                                       maxlength="22" required>
                                @error('phone1')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror>
                            </div>
                        </div>

                        <div class="form-group row">
                            <label class="col-sm-2 col-form-label required">Email</label>
                            <div class="col-sm-10">
                                <input type="email" name="email"
                                       class="form-control @error('email') is-invalid @enderror"
                                       value="{{ old('email', $customer?->email) }}"
                                       maxlength="22" required>
                                @error('email')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror>
                            </div>
                        </div>

                        <div class="form-group row">
                            <label class="col-sm-2 col-form-label">Tipe Partner</label>
                            <div class="col-sm-10">
                                <input type="number" name="tipe_partner"
                                       class="form-control @error('tipe_partner') is-invalid @enderror"
                                       value="{{ old('tipe_partner', $customer?->tipe_partner ?? 1) }}"
                                       min="1" max="9">
                                @error('tipe_partner')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror>
                            </div>
                        </div>

                        <div class="form-group row">
                            <label class="col-sm-2 col-form-label">Status Aktif</label>
                            <div class="col-sm-10">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="flag_active"
                                           value="1" @if(!$customer || $customer->flag_active == 1) checked @endif>
                                    <label class="form-check-label">Aktif</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="flag_active"
                                           value="0" @if($customer && $customer->flag_active == 0) checked @endif>
                                    <label class="form-check-label">Non-Aktif</label>
                                </div>
                            </div>
                        </div>

                        <button type="submit"
                                class="btn {{ $customer ? 'btn-warning' : 'btn-primary' }} w-100 mt-3">
                            <i class="fas {{ $customer ? 'fa-edit' : 'fa-save' }}"></i>
                            {{ $customer ? 'Perbarui' : 'Simpan' }} Customer
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection