<div class="conv-sidebar-block">
    <div class="panel-group accordion accordion-empty">
        <div class="panel panel-default @if ($load) wcst-loading @endif" id="wcst-shipments">
            @include('woocommerceshiptastic::partials/shipments_list')
        </div>
    </div>
</div>

@section('javascript')
    @parent
    initWcShiptastic({!! json_encode($customer_emails, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}, {{ (int) $load }});
@endsection
