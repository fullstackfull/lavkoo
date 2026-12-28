let businessIdentity = $('.business-identity');
businessIdentity.on('change', function(){
    let value = $(this).val();
    $('.identity-number').empty().html(value)
});
businessIdentity.on('dblclick',function (){
    let isChecked = $(this).prop('checked');
    $(this).prop('checked', !isChecked);
})
