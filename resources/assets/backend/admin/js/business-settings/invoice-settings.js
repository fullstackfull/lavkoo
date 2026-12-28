let businessIdentity = $('.business-identity');
businessIdentity.on('change', function(){
    $('.identity-number').text($(this).closest('label').text().trim());
});
businessIdentity.on('dblclick',function (){
    let isChecked = $(this).prop('checked');
    $(this).prop('checked', !isChecked);
})
