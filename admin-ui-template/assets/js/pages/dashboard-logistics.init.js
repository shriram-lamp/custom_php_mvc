(function () {
    var mountedCharts = {};

    function parseJsonAttr(element, attrName) {
        var rawValue = element.getAttribute(attrName);
        if (!rawValue) {
            return null;
        }
        try {
            return JSON.parse(rawValue);
        } catch (err) {
            console.warn("Invalid JSON for", attrName, err);
            return null;
        }
    }

    function resolveColors(element) {
        var colorsAttr = element.getAttribute("data-colors");
        if (!colorsAttr) {
            return [];
        }
        var parsed;
        try {
            parsed = JSON.parse(colorsAttr);
        } catch (err) {
            console.warn("Invalid color definition", err);
            return [];
        }
        return parsed.map(function (value) {
            var cleanValue = value.trim();
            if (cleanValue.indexOf("--") === 0) {
                var cssValue = getComputedStyle(document.documentElement).getPropertyValue(cleanValue);
                return cssValue || cleanValue;
            }
            return cleanValue;
        });
    }

    function buildChartOptions(element, series, categories, type) {
        var declaredHeight = parseInt(element.getAttribute("data-height"), 10);
        var inlineHeight = parseInt(element.style.height, 10);
        var height = declaredHeight || inlineHeight || 320;
        var colors = resolveColors(element);
        var options = {
            series: series,
            chart: {
                type: type,
                height: height,
                toolbar: { show: false }
            },
            colors: colors,
            dataLabels: { enabled: false },
            stroke: { curve: "smooth", width: type === "bar" ? 0 : 3 },
            fill: { opacity: type === "area" ? 0.2 : 1 },
            legend: {
                show: series.length > 1,
                position: "top",
                horizontalAlign: "right"
            },
            grid: {
                strokeDashArray: 4,
                padding: { left: 8, right: 8 }
            },
            tooltip: {
                shared: true,
                y: {
                    formatter: function (value) {
                        return typeof value === "number" ? value.toFixed(1) : value;
                    }
                }
            }
        };

        if (categories && categories.length) {
            options.xaxis = {
                categories: categories,
                axisTicks: { show: false },
                axisBorder: { show: false },
                labels: { style: { fontSize: "11px" } }
            };
        }

        if (type === "bar") {
            options.plotOptions = {
                bar: {
                    columnWidth: "45%",
                    borderRadius: 6
                }
            };
        }

        return options;
    }

    function renderChart(element) {
        if (element.dataset.chartMounted === "true") {
            return;
        }

        var series = parseJsonAttr(element, "data-series");
        if (!series || !series.length) {
            return;
        }

        var categories = parseJsonAttr(element, "data-categories") || [];
        var chartType = element.getAttribute("data-chart") || "line";
        var chartId = element.getAttribute("id") || "chart-" + Date.now();

        if (mountedCharts[chartId]) {
            mountedCharts[chartId].destroy();
        }

        var options = buildChartOptions(element, series, categories, chartType);
        var chartInstance = new ApexCharts(element, options);
        chartInstance.render();
        mountedCharts[chartId] = chartInstance;
        element.dataset.chartMounted = "true";
    }

    function bootCharts() {
        if (typeof ApexCharts === "undefined") {
            return;
        }
        document.querySelectorAll(".apex-charts[data-series]").forEach(renderChart);
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", bootCharts);
    } else {
        bootCharts();
    }

    window.addEventListener("pageshow", bootCharts);
})();
