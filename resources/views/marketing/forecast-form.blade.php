@extends('layouts.app')

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-md-12">
            <div class="card card-outline card-success">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-fw fa-chart-line"></i>
                        Input Forecast Achievement
                    </h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('marketing.forecast.store') }}">
                        @csrf

                        <div class="form-group row">
                            <label class="col-sm-3 col-form-label required">Customer</label>
                            <div class="col-sm-9">
                                <select name="cus_id" class="form-control select2" required>
                                    <option value="">-- Pilih Customer --</option>
                                    @foreach($customers as $cId => $cName)
                                        <option value="{{ $cId }}">{{ $cName }}</option>
                                    @endforeach
                                </select>
                                @error('cus_id')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="form-group row">
                            <label class="col-sm-3 col-form-label required">Persentase Forecast</label>
                            <div class="col-sm-9">
                                <input type="number" name="pencapaian_foecast_persentase"
                                       class="form-control @error('pencapaian_foecast_persentase') is-invalid @enderror"
                                       min="0" max="100" step="0.01"
                                       value="{{ old('pencapaian_foecast_persentase') }}"
                                       required>
                                @error('pencapaian_foecast_persentase')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror>
                            </div>
                        </div>

                        <div class="form-group row">
                            <label class="col-sm-3 col-form-label">ID Laporan CSO</label>
                            <div class="col-sm-9">
                                <input type="number" name="id_laporan_cso"
                                       class="form-control @error('id_laporan_cso') is-invalid @enderror"
                                       value="{{ old('id_laporan_cso') }}">
                                @error('id_laporan_cso')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="form-group row">
                            <label class="col-sm-3 col-form-label">Catatan</label>
                            <div class="col-sm-9">
                                <textarea name="note" class="form-control"
                                          rows="3"
                                          placeholder="Catatan tentang forecast achievement...">{{ old('note') }}</textarea>
                                @error('note')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <button type="submit"
                                class="btn btn-success w-100 mt-3">
                            <i class="fas fa-save"></i> Simpan Forecast
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection