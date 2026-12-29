"use strict";

$(document).ready(function() {
    let activeId = $('.select_shipping_address.active').attr('id');
    if(activeId){
        let shipping_value = $('.selected_' + activeId).val();
        shipping_method_select(shipping_value)
    }

    let billingsActiveId = $('.select_billing_address.active').attr('id');
    if(billingsActiveId){
        let billing_value = $('.selected_' + billingsActiveId).val();
        billing_method_select(billing_value)
    }
})

/** What becomes of the address that is written in the form: a saved one is changed for good, a new one is kept, and without the tick either serves this order alone. */
function whatBecomesOfTheAddress(id, isBilling) {
    const field = isBilling ? 'billing_method_id' : 'shipping_method_id', isSaved = Number(id) > 0;
    const box = isSaved ? (isBilling ? 'update_billing_address' : 'update_address') : (isBilling ? 'save_address_billing' : 'save_address');
    const words = $(isSaved ? '#message-update-this-address' : '#message-save-this-address').data('text');
    const kept = `<input type="hidden" name="${field}" id="${field}" value="${id}">`;
    if (isBilling) $('input#billing_method_id').remove();

    return words ? `${kept}<input type="checkbox" name="${box}" id="${box}"><span class="lk-choice__mark" aria-hidden="true"></span><span class="lk-choice__said">${words}</span>` : kept;
}

function shipping_method_select(get_value){
    const shipping_value = JSON.parse(get_value);
    $('#name').val(shipping_value.contact_person_name);
    $('[name="phone"]').val(shipping_value.phone);
    $('#address').val(shipping_value.address);
    $('#city').val(shipping_value.city);
    $('#select2-zip-container').val(shipping_value.zip).selectpicker('refresh');
    $('#zip').val(shipping_value.zip);
    $('#country').val(shipping_value.country).selectpicker('refresh');
    chooseAddressType($('#address_type'), shipping_value.address_type);
    $('#save_address_label').html(whatBecomesOfTheAddress($('.select_shipping_address.active input[name="shipping_method_id"]').val() || 0, false));
    // An address without a place on the map says so: it must not keep the place of the one that was chosen before.
    $('[name="latitude"]').val(shipping_value.latitude ?? '');
    $('[name="longitude"]').val(shipping_value.longitude ?? '');
}

// An address may name a type the list has no line for, and a list with no line chosen refuses the whole address.
function chooseAddressType(list, type) {
    list.val(type);
    if (!list.val()) {
        list.val('others');
    }
}

function billing_method_select(get_billing_value){
    const billing_value = JSON.parse(get_billing_value);
    $('#billing_contact_person_name').val(billing_value.contact_person_name);
    $('[name="billing_phone"]').val(billing_value.phone);
    $('#billing_address').val(billing_value.address);
    $('#billing_city').val(billing_value.city);
    $('#billing_zip').val(billing_value.zip).selectpicker('refresh');
    $('#billing_country').val(billing_value.country).selectpicker('refresh');
    chooseAddressType($('#billing_address_type'), billing_value.address_type);
    $('#save-billing-address-label').html(whatBecomesOfTheAddress($('.select_billing_address.active input[name="billing_method_id"]').val() || 0, true));
    $('[name="billing_latitude"]').val(billing_value.latitude ?? '');
    $('[name="billing_longitude"]').val(billing_value.longitude ?? '');
}

/* A label is pressed: it fills the form and folds it away, unless something in it is missing. The blank one opens an empty form that keeps the person and the country. */
$(document).on('click', '.lk-parcel-label', function () {
    const form = $(this).closest('form'), isBilling = this.matches('.select_billing_address, [data-lk-new-address="billing"]'), isBlank = this.hasAttribute('data-lk-new-address');
    form.find('.lk-parcel-label').removeClass('active').attr('aria-pressed', 'false');
    $(this).addClass('active').attr('aria-pressed', 'true');
    const value = isBlank ? JSON.stringify({
        contact_person_name: $(isBilling ? '#billing_contact_person_name' : '#name').val(),
        phone: $(isBilling ? '#billing_phone' : '#phone').val(),
        country: $(isBilling ? '#billing_country' : '#country').val(),
        address: '', city: '', zip: '', address_type: 'home',
    }) : $('.selected_' + this.id).val();
    isBilling ? window.billing_method_select(value) : window.shipping_method_select(value);
    form.find('details').prop('open', isBlank || JSON.parse(value).needs_completion === true).toggleClass('is-new', isBlank);
    if (isBlank) form.find('details').find(isBilling ? '#billing_city, #billing-region-input' : '#city, #ship-region-input').filter(':visible').first().trigger('focus');
});

$(document).on('change', '#is_check_create_account', function () {
    $('.is_check_create_account_password_group').prop('hidden', !this.checked);
});

$(document).on('click', '[data-lk-see]', function () {
    const field = document.getElementById(this.dataset.lkSee), isSeen = field.type === 'password';
    field.type = isSeen ? 'text' : 'password';
    this.setAttribute('aria-pressed', String(isSeen));
});

/** After a refusal every field that is still empty is marked, and the first of them is brought into sight. */
function showWhatIsMissing() {
    const isEmpty = (field) => !field.value && field.offsetParent !== null || (!field.value && field.closest('details:not([open])'));
    const missing = [...document.querySelectorAll('#address-form [aria-required], #address-form [required], #billing-address-form [aria-required]')].filter((field) => field.type !== 'hidden' && !field.closest('[hidden]') && isEmpty(field))
        .filter((field) => !field.closest('#billing-address-form') || !$('#same_as_shipping_address').is(':checked'));
    missing.forEach((field) => field.setAttribute('aria-invalid', 'true'));
    if (!missing.length) return 0;
    const fold = missing[0].closest('details');
    if (fold) fold.open = true;
    missing[0].scrollIntoView({ block: 'center', behavior: window.lk?.still() ? 'auto' : 'smooth' });
    missing[0].focus({ preventScroll: true });
    return missing.length;
}

$(document).on('input change', '[aria-invalid="true"]', function () { this.removeAttribute('aria-invalid'); });

let defaultLatitudeAddressValue = $('#default-latitude-address').data('value');
let defaultLongitudeAddressValue = $('#default-longitude-address').data('value');
async function initAutocomplete() {
    var myLatLng = {
        lat: defaultLatitudeAddressValue,
        lng: defaultLongitudeAddressValue
    };
    const { Map } = await google.maps.importLibrary("maps");
    const { AdvancedMarkerElement } = await google.maps.importLibrary("marker");
    const map = new google.maps.Map(document.getElementById("location_map_canvas"), {
        center: {
            lat: defaultLatitudeAddressValue,
            lng: defaultLongitudeAddressValue
        },
        zoom: 13,
        mapId: "roadmap",
    });

    var marker = new AdvancedMarkerElement({
        position: myLatLng,
        map: map,
    });

    marker.setMap(map);
    var geocoder = geocoder = new google.maps.Geocoder();
    google.maps.event.addListener(map, 'click', function (mapsMouseEvent) {
        var coordinates = JSON.stringify(mapsMouseEvent.latLng.toJSON(), null, 2);
        coordinates = JSON.parse(coordinates);
        var latlng = new google.maps.LatLng(coordinates['lat'], coordinates['lng']);
        marker.position={lat:coordinates['lat'], lng:coordinates['lng']};
        map.panTo(latlng);

        document.getElementById('latitude').value = coordinates['lat'];
        document.getElementById('longitude').value = coordinates['lng'];

        geocoder.geocode({'latLng': latlng}, function (results, status) {

            if (status == google.maps.GeocoderStatus.OK) {
                if (results[1]) {
                    document.getElementById('address').value = results[1].formatted_address;

                    let systemCountryRestrictStatus = $('#system-country-restrict-status').data('value');
                    if (systemCountryRestrictStatus) {
                        const countryObject = findCountryObject(results[1].address_components);
                        deliveryRestrictedCountriesCheck(countryObject.long_name, '.location-map-canvas-area', '#address')
                    }
                }
            }
        });
    });

    const input = document.getElementById("pac-input");
    const searchBox = new google.maps.places.SearchBox(input);
    map.controls[google.maps.ControlPosition.TOP_CENTER].push(input);
    map.addListener("bounds_changed", () => {
        searchBox.setBounds(map.getBounds());
    });
    let markers = [];

    searchBox.addListener("places_changed", () => {
        const places = searchBox.getPlaces();

        if (places.length == 0) {
            return;
        }
        markers.forEach((marker) => {
            marker.setMap(null);
        });
        markers = [];

        const bounds = new google.maps.LatLngBounds();
        places.forEach((place) => {
            if (!place.geometry || !place.geometry.location) {
                return;
            }
            var mrkr = new AdvancedMarkerElement({
                map,
                title: place.name,
                position: place.geometry.location,
            });

            google.maps.event.addListener(mrkr, "click", function (event) {
                document.getElementById('latitude').value = this.position.lat();
                document.getElementById('longitude').value = this.position.lng();

            });

            markers.push(mrkr);

            if (place.geometry.viewport) {

                bounds.union(place.geometry.viewport);
            } else {
                bounds.extend(place.geometry.location);
            }
        });
        map.fitBounds(bounds);
    });
}

$(document).on("keydown", "input", function (e) {
    if (e.which == 13) e.preventDefault();
})

async function initAutocompleteBilling() {
    var myLatLng = {
        lat: defaultLatitudeAddressValue,
        lng: defaultLongitudeAddressValue
    };
    const { Map } = await google.maps.importLibrary("maps");
    const { AdvancedMarkerElement } = await google.maps.importLibrary("marker");
    const map = new google.maps.Map(document.getElementById("location_map_canvas_billing"), {
        center: {
            lat: defaultLatitudeAddressValue,
            lng: defaultLongitudeAddressValue
        },
        zoom: 13,
        mapId: "roadmap",
    });

    var marker = new AdvancedMarkerElement({
        map,
        position: myLatLng,
    });

    marker.setMap(map);
    var geocoder = geocoder = new google.maps.Geocoder();
    google.maps.event.addListener(map, 'click', function (mapsMouseEvent) {
        var coordinates = JSON.stringify(mapsMouseEvent.latLng.toJSON(), null, 2);
        coordinates = JSON.parse(coordinates);
        var latlng = new google.maps.LatLng(coordinates['lat'], coordinates['lng']);
        marker.position={lat:coordinates['lat'], lng:coordinates['lng']};
        map.panTo(latlng);

        document.getElementById('billing_latitude').value = coordinates['lat'];
        document.getElementById('billing_longitude').value = coordinates['lng'];

        geocoder.geocode({'latLng': latlng}, function (results, status) {
            if (status == google.maps.GeocoderStatus.OK) {
                if (results[1]) {
                    document.getElementById('billing_address').value = results[1].formatted_address;

                    let systemCountryRestrictStatus = $('#system-country-restrict-status').data('value');
                    if (systemCountryRestrictStatus) {
                        const countryObject = findCountryObject(results[1].address_components);
                        deliveryRestrictedCountriesCheck(countryObject.long_name, '.location-map-billing-canvas-area', '#billing_address')
                    }
                }
            }
        });
    });


    const input = document.getElementById("pac-input-billing");
    const searchBox = new google.maps.places.SearchBox(input);
    map.controls[google.maps.ControlPosition.TOP_CENTER].push(input);

    map.addListener("bounds_changed", () => {
        searchBox.setBounds(map.getBounds());
    });
    let markers = [];

    searchBox.addListener("places_changed", () => {
        const places = searchBox.getPlaces();

        if (places.length == 0) {
            return;
        }

        markers.forEach((marker) => {
            marker.setMap(null);
        });
        markers = [];

        const bounds = new google.maps.LatLngBounds();
        places.forEach((place) => {
            if (!place.geometry || !place.geometry.location) {
                return;
            }
            var mrkr = new AdvancedMarkerElement({
                map,
                title: place.name,
                position: place.geometry.location,
            });

            google.maps.event.addListener(mrkr, "click", function (event) {
                document.getElementById('billing_latitude').value = this.position.lat();
                document.getElementById('billing_longitude').value = this.position.lng();

            });

            markers.push(mrkr);

            if (place.geometry.viewport) {

                bounds.union(place.geometry.viewport);
            } else {
                bounds.extend(place.geometry.location);
            }
        });
        map.fitBounds(bounds);
    });
}

$(document).on("keydown", "input", function (e) {
    if (e.which == 13) e.preventDefault();
});

function checkoutFromShipping(button) {
    const physical_product = $('#physical_product').val();
    const billing_address_same_shipping = physical_product === 'yes' && $('#same_as_shipping_address').is(':checked');

    let isCheckCreateAccount = $('#is_check_create_account');
    let customerPassword = $('#customer_password');
    let customerConfirmPassword = $('#customer_confirm_password');
    let marketingAnswers = {};

    // The account card stands outside both address forms, so what it asks is gathered here. An empty box posts the 0 beside it.
    if (isCheckCreateAccount.prop("checked")) {
        $('.is_check_create_account_password_group input[name^="marketing_consent_"]').serializeArray().forEach(function (answer) {
            marketingAnswers[answer.name] = answer.value;
        });
    }

    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="_token"]').attr('content')
        }
    });
    $.post({
        url: $('#route-customer-choose-shipping-address-other').data('url'),
        data: Object.assign({
            physical_product: physical_product,
            shipping: physical_product === 'yes' ? $('#address-form').serialize() : null,
            billing: $('#billing-address-form').serialize(),
            billing_addresss_same_shipping: billing_address_same_shipping,
            is_check_create_account: isCheckCreateAccount && isCheckCreateAccount.prop("checked") ? 1 : 0,
            customer_password: customerPassword ? customerPassword.val() : null,
            customer_confirm_password: customerConfirmPassword ? customerConfirmPassword.val() : null,
        }, marketingAnswers),

        beforeSend: () => window.lk?.waits(button, true),
        success: function (data) {
            if (data.errors) return refuseTheAddress(data.errors, button);
            location.href = $('#route-checkout-payment').data('url');
        },
        error: (data) => refuseTheAddress(data.responseJSON?.errors, button),
    });
}

function refuseTheAddress(errors, button) {
    window.lk?.waits(button, false);
    // The server names the first thing it asks for; while fields are empty they are all marked and the sentence speaks of all of them.
    const isIncomplete = showWhatIsMissing() > 0;
    const said = isIncomplete ? $('#route-customer-choose-shipping-address-other').data('missing') : errors;
    [].concat(said || inTheirWords('An error occurred. Please try again.')).forEach((one) => toastr.error(one.message || one, { CloseButton: true, ProgressBar: true }));
}

/** Called by Google's script. A page may ask for one address only, and then has one map. */
function mapsShopping() {
    if (document.getElementById('location_map_canvas')) initAutocomplete();
    if (document.getElementById('location_map_canvas_billing')) initAutocompleteBilling();
}
