<?php   
    $status = config('constants.PACKAGE_STATUS');
    
?> 
@extends('crudbooster::admin_template')


@push('head')
    <link rel='stylesheet' href='<?php echo asset("vendor/crudbooster/assets/select2/dist/css/select2.min.css")?>'/>
    <style type="text/css">
        .select2-container--default .select2-selection--single {
            border-radius: 0px !important
        }

        .select2-container .select2-selection--single {
            height: 35px
        }

        .select2-container--default .select2-selection--multiple .select2-selection__choice {
            background-color: #3c8dbc !important;
            border-color: #367fa9 !important;
            color: #fff !important;
        }

        .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
            color: #fff !important;
        }
    </style>
@endpush

@section('content')

<div class="alert alert-warning" id="waiting-and-new-packages-alert" style="display: none;">
    <button type="button" class="close" data-dismiss="alert" aria-hidden="true">×</button>
    <h4><i class="icon fa fa-info"></i>تنبيه!</h4>
    <p id="waiting-and-new-packages-message-old-p" style="display: none;">يرجى الانتباه هناك طلبات قديمة لم تتم معالجتها بعد وهي <span id="waiting-and-new-packages-message-old"></span></p>
    <p id="waiting-and-new-packages-message-new-p" style="display: none;">لديك طلبات جديدة من المتعاقدين لديك <span id="waiting-and-new-packages-message-new-count"></span></p>
</div>
<div class="row">
    <div class="col-sm-12">
        <div class="box">
            <form method="GET" id="dateForm">
                <div class="box-header">
                    <div class="row">
                        
                        <div class="col-lg-6">
                            <div class="form-group form-datepicker header-group-0 " id="form-group-delivery_date_to" style="">
                                <label class="control-label col-sm-4">
                                    التاريخ
                                </label>
                                <div class="col-sm-8">
                                    <div class="input-group w-100" style="width: 100%">
                                        <input type="text" name="datefilter" class="form-control notfocus input_date w-100" value="{{ request('datefilter') ?? \Carbon\Carbon::today()->format('m/d/Y') . ' - ' . \Carbon\Carbon::today()->format('m/d/Y') }}" style="width: 100%"/>
                                    </div>
                                    <p class="help-block"></p>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <div class="form-group form-datepicker header-group-0 " id="form-group-area_id" style="">
                                <label class="control-label col-sm-4">
                                    المنطقة
                                </label>
                                <div class="col-sm-8">
                                    <div class="input-group" style='width:100%'>
                                        <select style='width:100%' class='form-control select2' id="area_id" name="area_id">
                                            <option value="null">الكل</option>
                                            @foreach ($areas as $item)
                                                <option {{$selected_area == $item->id ? 'selected' : ''}} value="{{$item->id}}">{{$item->name}}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <p class="help-block"></p>
                                </div>
                            </div>
                        </div>
                        
                    </div>
                    <div class="row">
                        <div class="col-lg-6">
                            <div class="form-group form-datepicker header-group-0 " id="form-group-area_id" style="">
                                <label class="control-label col-sm-4">
                                    رقم الشحنة
                                </label>
                                <div class="col-sm-8">
                                    <div class="input-group" style="width: 100%">
                                        <input type="text" title="ID"  class="form-control notfocus" name="package_id" id="package_id" value="{{$selected_package_id}}">
                                    </div>
                                    <p class="help-block"></p>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <div class="form-group form-datepicker header-group-0 " id="form-group-area_id" style="">
                                <label class="control-label col-sm-4">
                                    المندوب
                                </label>
                                <div class="col-sm-8">
                                    <div class="input-group" style='width:100%'>
                                        <select style='width:100%' class='form-control select2' id="delivery_id" name="delivery_id">
                                            <option value="null">الكل</option>
                                            @foreach ($deliveries as $item)
                                                <option {{$selected_delivery == $item->id ? 'selected' : ''}} value="{{$item->id}}">{{$item->name}}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <p class="help-block"></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-lg-6">
                            <div class="form-group form-datepicker header-group-0 " id="form-group-area_id" style="">
                                <label class="control-label col-sm-4">
                                    البائع
                                </label>
                                <div class="col-sm-8">
                                    <div class="input-group" style='width:100%'>
                                        <select style='width:100%' class='form-control select2' id="seller_id" name="seller_id">
                                            <option value="null">الكل</option>
                                            @foreach ($sellers as $item)
                                                <option {{$selected_seller == $item->id ? 'selected' : ''}} value="{{$item->id}}">{{$item->seller_name}}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <p class="help-block"></p>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <div class="form-group form-datepicker header-group-0 " id="form-group-area_id" style="">
                                <label class="control-label col-sm-4">
                                    الزبون
                                </label>
                                <div class="col-sm-8">
                                    <div class="input-group" style='width:100%'>
                                        <select style='width:100%' class='form-control' id="customer_id" name="customer_id">
                                            <option value="null">الكل</option>
                                            @if ($selected_customer_model)
                                                <option selected value="{{ $selected_customer_model->id }}">{{ $selected_customer_model->name }}</option>
                                            @endif
                                        </select>
                                    </div>
                                    <p class="help-block"></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-lg-6">
                            <div class="form-group form-datepicker header-group-0 " id="form-group-area_id" style="">
                                <label class="control-label col-sm-4">
                                    الحالة
                                </label>
                                <div class="col-sm-8">
                                    <div class="input-group" style='width:100%'>
                                        <select style='width:100%' class='form-control select2' id="package_status" name="package_status">
                                            <option value="null">الكل</option>
                                            @foreach ($status as $index => $item)
                                                <option {{$selected_status == $index && $index != null ? 'selected' : ''}} value="{{$index}}">{{$item}}</option>
                                            @endforeach     
                                        </select>
                                    </div>
                                    <p class="help-block"></p>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <div class="form-group form-datepicker header-group-0 " id="form-group-area_id" style="">
                                <label class="control-label col-sm-4">
                                   الشحنات المطلوب توصيلها لشركة شحن مثل ترابط
                                </label>
                                <div class="col-sm-8">
                                    <div class="input-group" style='width:100%'>
                                        <select style='width:100%' class='form-control select2' id="shipments_packages_only" name="shipments_packages_only">
                                            <option {{$selected_shipments_packages_only == 0 ? 'selected' : ''}} value="0">لا، الكل</option>
                                            <option {{$selected_shipments_packages_only == 1 ? 'selected' : ''}} value="1">نعم فقط الشحنات المتعلقة بشركات الشحن </option>
                                        </select>
                                    </div>
                                    <p class="help-block"></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-lg-12">
                            <button class="btn btn-sm btn-success btn-edit" type="submit">بحث</button>
                        </div>
                    </div>
                </div> 
            </form>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-sm-12">
        <div class="box">
            <div class="box-body">
                <table id="packages-table"  class="table table-hover table-striped table-bordered">
                    <thead>
                        <tr>
                            <th>رقم الشحنة</th>
                            <th>اسم البائع</th>
                            <th>اسم الزبون</th>
                            <th>رقم هاتف الزبون</th>
                            <th>المندوب</th>
                            <th>المنطقة</th>
                            <th>العنوان</th>
                            <th>الحالة</th>
                            <th>تاريخ التوصيل</th>
                            <th>سعر الشحنة</th>
                            <th>كلفة الشحن</th>
                            <th>جهة تحمّل تكلفة التوصيل</th>
                            <th>توصيل لشركة شحن</th>
                            <th>تكلفة الشحن</th>
                            <th>العمليات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($packages as $item)
                            <tr>
                                <td>{{$item['id']}}</td>
                                <td>{{$item['seller']['seller_name']}}</td>
                                <td>{{$item['customer']['name']}}</td>
                                <td>{{$item['customer']['phone_number']}}</td>
                                <td>{{$item['delivery']['name']}}</td>
                                <td>{{$item['area']['name']}}</td>
                                <td>{{$item['location_text']}}</td>
                                <td>
                                    @php
                                        $status_name = $status[$item['status']] ?? 'حالة غير معروفة';
                                        $failure_details = '';

                                        if($item['status'] != 1 && !($item['status'] == 5 && $item['delivery_date'] == today()->toDateString())){
                                            
                                            if (/*$item['status'] == 3 &&*/ (!empty($item['failure_reason']) || !empty($item['custom_reason']) || !empty($item['reschedule_date']))) {

                                                if (!empty($item['failure_reason'])) {
                                                    $failure_details .= ' (السبب: ' . getReasonMessage($item['failure_reason']) . ')';
                                                }

                                                if (!empty($item['custom_reason'])) {
                                                    $failure_details .= ' | (ملاحظات المندوب: ' . $item['custom_reason'] . ')';
                                                }

                                                if (!empty($item['reschedule_date']) && $item['status'] === 5) {
                                                    $reschedule_date = date('Y-m-d', strtotime($item['reschedule_date']));
                                                    $failure_details .= ' | (تمت إعادة الجدولة: ' . $reschedule_date . ')';
                                                }
                                            }
                                            $status_name = $status_name . " " . $failure_details;
                                        }
                                    @endphp
                                    @if ($item->postponed_row)
                                        <span class="label label-warning">مؤجلة إلى {{ $item->delivery_date ?? '---' }}</span>
                                        @if ($item->failure_reason)
                                            <br><small>السبب: {{ getReasonMessage($item->failure_reason) }}</small>
                                        @endif
                                        @if ($item->custom_reason)
                                            <br><small>ملاحظات المندوب: {{ $item->custom_reason }}</small>
                                        @endif
                                    @else
                                        {{$status_name}}
                                    @endif
                                </td>
                                <td>
                                    {{$item['delivery_date']}}
                                    @if ($previous = $item->previousDeliveryDates())
                                        <br><span class="label label-warning">مؤجلة</span>
                                        <small>من: {{ implode('، ', $previous) }}</small>
                                    @endif
                                </td>
                                <td>{{ $item->postponed_row ? '' : $item['package_cost'] }}</td>
                                <td>{{ $item->postponed_row ? '' : $item['delivery_cost'] }}</td>
                                <td>{{ $item->postponed_row ? '' : (getDeliveryFeePayer($item['delivery_fee_payer'], $item['status'], $item['failure_reason']) ?? '---') }}</td>
                                <td>{{$item['shipments_company_name'] ?? '---'}}</td>
                                <td>{{ $item->postponed_row ? '' : ($item['cost_of_shipments'] ?? '---') }}</td>
                                <td>
                                    <button class="btn btn-xs btn-success btn-edit" onclick="updatePackageStatusModal({{$item['id']}}, '{{$item['status']}}')">تعديل الحالة</button>
                                    <button class="btn btn-xs btn-warning btn-edit btn-edit-info" data-package="{{ json_encode([
                                        'id' => $item->id,
                                        'delivery_date' => $item->delivery_date,
                                        'customer_name' => optional($item->Customer)->name,
                                        'customer_phone' => optional($item->Customer)->phone_number,
                                        'area_id' => $item->area_id,
                                        'package_cost' => $item->package_cost === null ? null : (int) $item->package_cost,
                                        'location_text' => $item->location_text,
                                        'location_link' => $item->location_link,
                                        'paid_amount' => $item->paid_amount,
                                    ]) }}">تعديل الشحنة</button>
                                    <button class="btn btn-xs btn-primary btn-edit" onclick="updatePackageDeliveryModal({{$item['id']}}, '{{$item['delivery_id']}}')">تعديل المندوب</button>
                                    <a class="btn btn-xs btn-success btn-edit" href="admin/packages/bill-of-lading/{{$item['id']}}" target="_blank">البوليصة</a>
                                    <button class="btn btn-xs btn-primary btn-edit" onclick="redirectToWhatsApp({{ json_encode((string) $item['customer']['phone_number']) }})">واتساب</button>
                                    <button class="btn btn-xs btn-primary btn-edit" onclick="updatePackageShipmentsModal({{$item['id']}}, '{{$item['shipments_company_name']}}', '{{$item['cost_of_shipments']}}')">اضافة أجور لشركة الشحن</button>
                                    <a class="btn btn-xs btn-warning btn-edit" href="/admin/packages/edit/{{$item['id']}}">تعديل كامل الشحنة</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-sm-12">
        <div class="box">
            <div class="box-body">
                <table id="delivery-table"  class="table table-hover table-striped table-bordered">
                    <thead>
                        <tr>
                            <th>اسم المندوب</th>
                            <th>رقم الهاتف</th>
                            <th>عدد القطع الكلي</th>
                            <th>عدد القطع المتبقية</th>
                            <th>المبلغ المستلم</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($delivery_workers as $item)
                            <tr>
                                <td>{{$item['name']}}</td>
                                <td>{{$item['phone_number']}}</td>
                                <td>{{$item['total_pieces_count']}}</td>
                                <td>{{$item['remaining_pieces']}}</td>
                                <td>{{$item['total_amount']}}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="statusModal" tabindex="-1" aria-labelledby="statusModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="statusModalLabel">تعديل حالة الشحنة</h5>
            </div>

            <div class="modal-body">
                <input type="hidden" name="package_id_status" id="package_id_status">
                <div class="mb-3">
                    <label for="new_status" class="form-label">حالة جديدة</label>
                    <select class="form-control" id="new_status" data-value="" required="" name="new_status">
                        <option value="">** Please select a Status</option> 
                        @foreach ($status as $index => $item)
                            <option value="{{$index}}">{{$item}}</option>
                        @endforeach      
                    </select>
                    
                </div>
                <div id="responseMessageStatus" class="text-success small"></div>
                <div id="responseErrorStatus" class="text-danger small"></div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary" onclick="updatePackageStatus()">تعديل</button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" onclick="closeModal('statusModal')">الغاء</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="deliveryModal" tabindex="-1" aria-labelledby="deliveryModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deliveryModalLabel">تعديل المندوب</h5>
            </div>

            <div class="modal-body">
                <input type="hidden" name="package_id_delivery" id="package_id_delivery">
                <div class="mb-3">
                    <label for="delivery_id" class="form-label">اختر مندوب جديد</label>
                    <select class="form-control" id="package_delivery_id" data-value="" required="" name="package_delivery_id">
                        <option value="">** رجاءً اختر مندوب</option>
                        @foreach ($deliveries as $item)
                            <option value="{{$item['id']}}">{{$item['name']}}</option>
                        @endforeach      
                    </select>
                    
                </div>
                <div id="responseMessageDelivery" class="text-success small"></div>
                <div id="responseErrorDelivery" class="text-danger small"></div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary" onclick="updatePackageDelivery()">تعديل</button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" onclick="closeModal('deliveryModal')">إلغاء</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="deliveryInfoModal" tabindex="-1" aria-labelledby="deliveryInfoModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deliveryInfoModalLabel">تعديل معلومات الشحنة</h5>
            </div>

            <div class="modal-body">
                <input type="hidden" name="package_id_delivery_info" id="package_id_delivery_info">
                <div class="mb-3">
                    <label for="delivery_date" class="form-label">تاريخ التوصيل</label>
                    <div class="input-group">
                        <span class="input-group-addon open-datetimepicker"><a><i class="fa fa-calendar "></i></a></span>
                        <input type="text" title="Delivery Date" readonly="" class="form-control notfocus input_date" name="delivery_date" id="delivery_date" value="">
                    </div>
                </div>
                <div class="mb-3">
                    <label for="quick_customer_name" class="form-label">اسم الزبون</label>
                    <input type="text" maxlength="191" class="form-control" id="quick_customer_name">
                </div>
                <div class="mb-3">
                    <label for="quick_customer_phone" class="form-label">رقم هاتف الزبون</label>
                    <input type="text" maxlength="50" class="form-control" id="quick_customer_phone">
                </div>
                <div class="mb-3">
                    <label for="quick_area_id" class="form-label">المنطقة (تغييرها يعيد حساب كلفة الشحن)</label>
                    <select class="form-control" id="quick_area_id">
                        <option value="">---</option>
                        @foreach ($areas as $area)
                            <option value="{{ $area->id }}">{{ $area->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label for="quick_package_cost" class="form-label">سعر الشحنة</label>
                    <input type="number" min="0" class="form-control" id="quick_package_cost">
                </div>
                <div class="mb-3">
                    <label for="location_text" class="form-label">عنوان الشحنة</label>
                    <input type="text" title="Location Text" maxlength="191" class="form-control" name="location_text" id="location_text" value="">
                </div>
                <div class="mb-3">
                    <label for="location_link" class="form-label">رابط عنوان الشحنة</label>
                    <input type="text" title="Location Link" maxlength="191" class="form-control" name="location_link" id="location_link" value="">
                </div>

                <div class="mb-3">
                    <label for="paid_amount" class="form-label">المبلغ المحصل من الشحنة</label>
                    <input type="number" title="Paid Amount" class="form-control" name="paid_amount" id="paid_amount" value="">
                </div>
                <div id="responseMessageDeliveryInfo" class="text-success small"></div>
                <div id="responseErrorDeliveryInfo" class="text-danger small"></div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary" onclick="updatePackageDeliveryInfo()">تعديل</button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" onclick="closeModal('deliveryInfoModal')">إلغاء</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="shipmentsModal" tabindex="-1" aria-labelledby="shipmentsModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="statusModalLabel">اضافة أجور لشركة الشحن</h5>
            </div>

            <div class="modal-body">
                <input type="hidden" name="package_id_shipments" id="package_id_shipments">
                <span style="color: red;"> بالضغط على زر تأكيد فأنت تؤكد على تسليم الشحنة لشركة الشحن وأن الشحنة أصبحت بحالة تم التوصيل </span>
                <div class="mb-3">
                    <label for="shipments_company_name" class="form-label">اسم شركة الشحن</label>
                    <input type="text" title="Shipments Company Name" class="form-control" name="shipments_company_name" id="shipments_company_name" value="" spellcheck="false" data-ms-editor="true" disabled>
                </div>
                <div class="mb-3">
                    <label for="cost_of_shipments" class="form-label">تكلفة الشحن</label>
                    <input type="number" title="Cost of Shipments" class="form-control" name="cost_of_shipments" id="cost_of_shipments" value="" spellcheck="false" data-ms-editor="true">
                </div>
                <div id="responseMessageShipments" class="text-success small"></div>
                <div id="responseErrorShipments" class="text-danger small"></div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary" onclick="updatePackageShipments()">تأكيد</button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" onclick="closeModal('shipmentsModal')">الغاء</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('bottom')
    <script src='<?php echo asset("vendor/crudbooster/assets/select2/dist/js/select2.full.min.js")?>'></script>
    <script>
        $(document).ready(function () {
            $('#delivery-table').DataTable({
                searching: false,
                lengthChange: false,
                pageLength: 30,
                language: {
                    url: '//cdn.datatables.net/plug-ins/1.13.6/i18n/ar.json'
                }
            });

            $('#packages-table').DataTable({
                searching: false,
                lengthChange: false,
                pageLength: 30,
                language: {
                    url: '//cdn.datatables.net/plug-ins/1.13.6/i18n/ar.json'
                }
            });

            $('.input_date').datepicker({
                format: 'yyyy-mm-dd',
                dateFormat: 'yy-mm-dd',
                autoclose: true
            });

            $('.open-datetimepicker').click(function () {
                $(this).next('.input_date').datepicker('show');
            });

            $('.open-datetimepicker1').click(function () {
                $(this).next('.input_date').datepicker('show');
            });

            /*$('#date').on('change', function () {
                $('#dateForm').submit();
            });*/
        });
        
        function closeModal(modal_id) {
            $('#' + modal_id).modal('hide');
        }

        function showSpinner() {
            $('.main-overlay').css('display', 'block');
            $('.spinner-loader').css('display', 'block');
        }

        function hideSpinner() {
            $('.main-overlay').css('display', 'none');
            $('.spinner-loader').css('display', 'none');
        }
    </script>

    <script>

        function updatePackageStatusModal(package_id, old_status) {
            $('#package_id_status').val(package_id);
            $('#responseMessageStatus').text('');
            $('#responseErrorStatus').text('');
            $('#new_status').val(old_status);
            $('#statusModal').modal('show');
        }

        function updatePackageStatus() {
            showSpinner();
            package_id = document.getElementById('package_id_status').value;
            new_status = document.getElementById('new_status').value;
            if(new_status == '') {
                document.getElementById('responseErrorStatus').innerHTML = "Please Select Status";
                return;
            }
            $.ajax({
                url: '/admin/update-package-status',
                type: 'POST',
                data: {
                    package_id: package_id,
                    new_status: new_status,
                    _token: '{{ csrf_token() }}'
                },
                success: function(response) {
                    document.getElementById('responseMessageStatus').innerHTML = "The status has been updated successfully";
                    hideSpinner();
                    setTimeout(function() {
                        location.reload(); // reloads the current page
                    }, 1000);
                },
                error: function(xhr, status, error) {
                    document.getElementById('responseErrorStatus').innerHTML = "Something wrong, please try again";
                    hideSpinner();
                }
            });
        }
    </script>

    <script>
        function updatePackageDeliveryModal(package_id, old_delivery) {
            $('#package_id_delivery').val(package_id);
            $('#responseMessageDelivery').text('');
            $('#responseErrorDelivery').text('');
            $('#package_delivery_id').val(old_delivery);
            $('#deliveryModal').modal('show');
        }

        function updatePackageDelivery() {
            showSpinner();
            package_id = document.getElementById('package_id_delivery').value;
            delivery_id = document.getElementById('package_delivery_id').value;
            $.ajax({
                url: '/admin/update-package-delivery',
                type: 'POST',
                data: {
                    package_id: package_id,
                    delivery_id: delivery_id,
                    _token: '{{ csrf_token() }}'
                },
                success: function(response) {
                    document.getElementById('responseMessageDelivery').innerHTML = "The delivery has been updated successfully";
                    hideSpinner();
                    setTimeout(function() {
                        location.reload(); // reloads the current page
                    }, 1000);
                },
                error: function(xhr, status, error) {
                    document.getElementById('responseErrorDelivery').innerHTML = "Something wrong, please try again";
                    hideSpinner();
                }
            });
        }
    </script>

    <script>
        // Delegated, because DataTables redraws the rows.
        $(document).on('click', '.btn-edit-info', function () {
            var item = $(this).data('package');
            $('#package_id_delivery_info').val(item.id);
            $('#responseMessageDeliveryInfo').text('');
            $('#responseErrorDeliveryInfo').text('');
            $('#delivery_date').val(item.delivery_date);
            $('#quick_customer_name').val(item.customer_name);
            $('#quick_customer_phone').val(item.customer_phone);
            $('#quick_area_id').val(item.area_id);
            $('#quick_package_cost').val(item.package_cost);
            $('#location_text').val(item.location_text);
            $('#location_link').val(item.location_link);
            $('#paid_amount').val(item.paid_amount);
            $('#deliveryInfoModal').modal('show');
        });

        function updatePackageDeliveryInfo() {
            showSpinner();
            $('#responseErrorDeliveryInfo').text('');
            $.ajax({
                url: '/admin/update-package-delivery-info',
                type: 'POST',
                data: {
                    package_id: $('#package_id_delivery_info').val(),
                    delivery_date: $('#delivery_date').val(),
                    customer_name: $('#quick_customer_name').val(),
                    customer_phone: $('#quick_customer_phone').val(),
                    area_id: $('#quick_area_id').val(),
                    package_cost: $('#quick_package_cost').val(),
                    location_text: $('#location_text').val(),
                    location_link: $('#location_link').val(),
                    paid_amount: $('#paid_amount').val(),
                    _token: '{{ csrf_token() }}'
                },
                success: function(response) {
                    document.getElementById('responseMessageDeliveryInfo').innerHTML = "The data has been updated successfully";
                    hideSpinner();
                    setTimeout(function() {
                        location.reload(); // reloads the current page
                    }, 1000);
                },
                error: function(xhr, status, error) {
                    $('#responseErrorDeliveryInfo').text((xhr.responseJSON && xhr.responseJSON.error) || 'Something wrong, please try again');
                    hideSpinner();
                }
            });
        }
    </script>

    <script>
        function redirectToWhatsApp(phoneNumber) {
            phoneNumber = '+963' + phoneNumber;
            const message = 'مرحبا! سيصل مندوب التوصيل قريبا'; // Optional pre-filled message
            const url = `https://wa.me/${phoneNumber}?text=${encodeURIComponent(message)}`;
            
            window.open(url, '_blank');
        }
    </script>

    <script type="text/javascript">
        $(function() {
            $('.select2').select2();

            $('#customer_id').select2({
                ajax: {
                    url: '/admin/customers-search',
                    dataType: 'json',
                    delay: 300,
                    data: function (params) {
                        return { q: params.term || '', page: params.page || 1 };
                    },
                    processResults: function (data, params) {
                        // "All" stays on top of the first page so the filter can be cleared.
                        if (!params.term && (params.page || 1) == 1) {
                            data.results.unshift({ id: 'null', text: 'الكل' });
                        }
                        return data;
                    }
                }
            });
        })
    </script>

    <script type="text/javascript">
        $(function() {

            $('input[name="datefilter"]').daterangepicker({
                autoUpdateInput: false,
                locale: {
                    cancelLabel: 'Clear'
                }
            });

            $('input[name="datefilter"]').on('apply.daterangepicker', function(ev, picker) {
                $(this).val(picker.startDate.format('MM/DD/YYYY') + ' - ' + picker.endDate.format('MM/DD/YYYY'));
            });

            $('input[name="datefilter"]').on('cancel.daterangepicker', function(ev, picker) {
                $(this).val('');
            });

        });
    </script>

    <script>
        function updatePackageShipmentsModal(package_id, shipments_company_name, cost_of_shipments) {
            $('#package_id_shipments').val(package_id);
            $('#shipments_company_name').val(shipments_company_name);
            $('#cost_of_shipments').val(cost_of_shipments);
            $('#responseMessageShipments').text('');
            $('#responseErrorShipments').text('');
            $('#shipmentsModal').modal('show');
        }

        function updatePackageShipments() {
            showSpinner();
            package_id = document.getElementById('package_id_shipments').value;
            cost_of_shipments = document.getElementById('cost_of_shipments').value;
            $.ajax({
                url: '/admin/update-package-shipments',
                type: 'POST',
                data: {
                    package_id: package_id,
                    cost_of_shipments: cost_of_shipments,
                    _token: '{{ csrf_token() }}'
                },
                success: function(response) {
                    document.getElementById('responseMessageShipments').innerHTML = "The data has been updated successfully";
                    hideSpinner();
                    setTimeout(function() {
                        location.reload(); // reloads the current page
                    }, 1000);
                },
                error: function(xhr, status, error) {
                    document.getElementById('responseErrorShipments').innerHTML = "Something wrong, please try again";
                    hideSpinner();
                }
            });
        }
    </script>

    <script>
        getWaitingAndNewPackages();
        setInterval(getWaitingAndNewPackages, 5 * 60 * 1000);
        function getWaitingAndNewPackages() {
            $.ajax({
                url: '/admin/waiting-and-new-packages',
                type: 'GET',
                success: function(response) {
                    console.log(response);
                    if(response.success) {
                        if(response.not_delivered_packages_count > 0 || response.new_packages_count > 0) {
                            $('#waiting-and-new-packages-alert').show();
                            if(response.not_delivered_packages_count > 0) {
                                $('#waiting-and-new-packages-message-old-p').show();
                                $('#waiting-and-new-packages-message-old').text(response.not_delivered_packages_ids);
                            } else {
                                $('#waiting-and-new-packages-message-old-p').hide();
                                $('#waiting-and-new-packages-message-old').text('');
                            }
                            if(response.new_packages_count > 0) {
                                $('#waiting-and-new-packages-message-new-p').show();
                                $('#waiting-and-new-packages-message-new-count').text(response.new_packages_count);
                            } else {
                                $('#waiting-and-new-packages-message-new-p').hide();
                                $('#waiting-and-new-packages-message-new').text('');
                            }
                            return;
                        } 
                    }
                    $('#waiting-and-new-packages-alert').hide();
                }
            });
        }
    </script>
@endpush
