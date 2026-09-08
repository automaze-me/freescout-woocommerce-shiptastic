<div class="conv-sidebar-block">
    <div class="panel-group accordion accordion-empty">
        <div class="panel panel-default @if ($load) wcst-loading @endif" id="wcst-shipments">
            @include('woocommerceshiptastic::partials/shipments_list')
        </div>
    </div>
</div>

@section('javascript')
    @parent
    initWcShiptastic({!! json_encode($customer_emails) !!}, {{ (int) $load }});
@endsection
