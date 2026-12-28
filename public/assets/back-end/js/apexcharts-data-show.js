let isMonthEarnChecked = false;
let count = 0;
let dateStart = 1;
let dateEnd = 31;
let currencySymbol =Boolean($('input[name=currency_symbol_show_status]').val()) === true ? $('#get-currency-symbol').data('currency-symbol'): '';
function setMonthResponsiveData() {
    let dateType =$('input[name=dateType]');
    if (dateType.val() === 'this_month' || (dateType.val() === 'custom_date' && (dateType.data('from') === dateType.data('to')))){
        isMonthEarnChecked = true;
        count = dateType.data('count');
        dateStart = dateType.data('start');
        dateEnd = dateType.data('end');
    }
}
setMonthResponsiveData();
let windowSize = getWindowSize();

function getApexChart(){
    let getData = $('#statistics-data');
    const statisticsValue = getData.data('statistics-value');
    let label = getData.data('label');
    if (windowSize.width < 767){
        label =  getLabelData(label,count,isMonthEarnChecked)
    }
    var chart = lavkooPanels.lineChart(document.getElementById("apex-line-chart"), {
        series: [
            {
                name: getData.data("statistics-title"),
                data: Object.values(statisticsValue)
            }
        ],
        labels: Object.values(label),
        written: (value) => currencySymbol + (/\p{L}/u.test(currencySymbol) ? '\u00A0' : '') + lavkooPanels.amount(value)
    });
    chart.render();
}

getApexChart();

function getLabelData(label,count,status){
    let mod = (count % 5);
    if (status === true ) {
        label.forEach((val, index) => {
            if (val % 5 === 0 || val === count || val===dateStart || val === dateEnd) {
                label[index] = (val !== count && mod <= 1 && (count - mod === val) ? '' : val);
            }else{
                label[index]='';
            }
        });
    }else {
        label.forEach((val, index) => {
            label[index]=val.substring(0,3);
        });
    }
    return label;
}
