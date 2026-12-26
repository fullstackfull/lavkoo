let isMonthEarnChecked = false;
let count = 0;
let dateStart = 1;
let dateEnd = 31;
let currencySymbol =
    Boolean($("input[name=currency_symbol_show_status]").val()) === true
        ? $("#get-currency-symbol").data("currency-symbol")
        : "";
function setMonthResponsiveData() {
    let dateType = $("input[name=dateType]");
    if (
        dateType.val() === "this_month" ||
        (dateType.val() === "custom_date" &&
            dateType.data("from") === dateType.data("to"))
    ) {
        isMonthEarnChecked = true;
        count = dateType.data("count");
        dateStart = dateType.data("start");
        dateEnd = dateType.data("end");
    }
}
setMonthResponsiveData();
function getWindowSize() {
    let width =
        window.innerWidth ||
        document.documentElement.clientWidth ||
        document.body.clientWidth;

    let height =
        window.innerHeight ||
        document.documentElement.clientHeight ||
        document.body.clientHeight;

    return { width: width, height: height };
}

let windowSize = getWindowSize();

function getApexChart() {
    let getData = $("#statistics-data");
    const statisticsValue = getData.data("statistics-value");
    let label = getData.data("label");
    label = getLabelData(label, count, false);
    var chart = lavkooPanels.lineChart(document.getElementById("apex-line-chart"), {
        series: [
            {
                name: getData.data("statistics-title"),
                data: Object.values(statisticsValue)
            }
        ],
        labels: Object.values(label),
        written: (value) => currencySymbol + lavkooPanels.amount(value)
    });
    chart.render();
}

getApexChart();

function getLabelData(label, count, status) {
    let mod = count % 5;
    let isSmallDevice = window.innerWidth < 767;

    console.log([
        label,
        status,
        count,
    ])

    if (status === true) {
        label.forEach((val, index) => {
            if (
                val % 5 === 0 ||
                val === count ||
                val === dateStart ||
                val === dateEnd
            ) {
                label[index] =
                    val !== count && mod <= 1 && count - mod === val ? "" : val;
            } else {
                label[index] = "";
            }
        });
    } else {
        label.forEach((val, index) => {
            let valStr = String(val);
            if (valStr.includes("-")) {
                let parts = valStr.split("-");
                let shortMonth = parts[0].substring(0, 3);
                let year = parts[1];
                label[index] = isSmallDevice
                    ? shortMonth
                    : shortMonth + "-" + year;
            } else {
                label[index] = isSmallDevice
                    ? valStr.substring(0, 3)
                    : valStr;
            }
        });
    }
    return label;
}
