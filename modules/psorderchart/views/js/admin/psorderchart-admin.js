$(document).ready(function() {
    var adminPsOrderChart = {
        init: function() {
            this.bindEvents();
            this.initAdminCharts();
        },
        
        bindEvents: function() {
            $('.refresh-data').on('click', function() {
                adminPsOrderChart.refreshChartData();
            });
            
            $('.filter-customer').on('change', function() {
                var customerId = $(this).val();
                if (customerId) {
                    adminPsOrderChart.loadCustomerCharts(customerId);
                }
            });
            
            $('.export-csv').on('click', function() {
                adminPsOrderChart.exportToCSV();
            });
        },
        
        initAdminCharts: function() {
            if (typeof adminPsChartData !== 'undefined') {
                this.createAdminChart(adminPsChartData);
            }
        },
        
        createAdminChart: function(data) {
            if (!data || !data.length) return;
            
            var ctx = document.getElementById('admin-chart-preview');
            if (!ctx) return;
            
            new Chart(ctx, {
                type: data.chartType === 'status' ? 'pie' : 'line',
                data: {
                    labels: data.map(function(item) { 
                        return data.chartType === 'status' ? item.status : item.date || item.month; 
                    }),
                    datasets: [{
                        label: 'Orders',
                        data: data.map(function(item) { return item.count; }),
                        backgroundColor: data.chartType === 'status' ? 
                            ['#FF6384', '#36A2EB', '#FFCE56', '#4BC0C0', '#9966FF', '#FF9F40'] :
                            'rgba(54, 162, 235, 0.2)',
                        borderColor: data.chartType === 'status' ? 
                            ['#FF6384', '#36A2EB', '#FFCE56', '#4BC0C0', '#9966FF', '#FF9F40'] :
                            'rgba(54, 162, 235, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: data.chartType === 'status' ? 'bottom' : 'top'
                        }
                    },
                    scales: data.chartType !== 'status' ? {
                        y: {
                            beginAtZero: true
                        }
                    } : {}
                }
            });
        },
        
        refreshChartData: function() {
            var customerId = $('.filter-customer').val();
            var chartType = $('.chart-type-selector').val();
            
            $.ajax({
                url: adminPsChartAjaxUrl,
                type: 'POST',
                data: {
                    action: 'refreshChart',
                    customer_id: customerId,
                    chart_type: chartType,
                    ajax: 1,
                    token: adminPsChartToken
                },
                beforeSend: function() {
                    $('.refresh-data').prop('disabled', true).html('<i class="icon-spinner"></i> Loading...');
                },
                success: function(response) {
                    if (response.success) {
                        adminPsOrderChart.updateChart(response.data);
                        adminPsOrderChart.showSuccess('Chart data refreshed successfully');
                    } else {
                        adminPsOrderChart.showError('Error refreshing chart data');
                    }
                },
                error: function() {
                    adminPsOrderChart.showError('Error communicating with server');
                },
                complete: function() {
                    $('.refresh-data').prop('disabled', false).html('<i class="icon-refresh"></i> Refresh');
                }
            });
        },
        
        loadCustomerCharts: function(customerId) {
            $.ajax({
                url: adminPsChartAjaxUrl,
                type: 'POST',
                data: {
                    action: 'loadCustomerCharts',
                    customer_id: customerId,
                    ajax: 1,
                    token: adminPsChartToken
                },
                beforeSend: function() {
                    $('#chart-loading').show();
                },
                success: function(response) {
                    if (response.success) {
                        adminPsOrderChart.displayCustomerCharts(response.charts);
                    } else {
                        adminPsOrderChart.showError('Error loading customer charts');
                    }
                },
                error: function() {
                    adminPsOrderChart.showError('Error communicating with server');
                },
                complete: function() {
                    $('#chart-loading').hide();
                }
            });
        },
        
        updateChart: function(data) {
            if (typeof Chart !== 'undefined' && window.adminChartInstance) {
                window.adminChartInstance.data = data;
                window.adminChartInstance.update();
            } else {
                location.reload();
            }
        },
        
        displayCustomerCharts: function(charts) {
            var container = $('#customer-charts-container');
            container.empty();
            
            charts.forEach(function(chart) {
                var chartHtml = '<div class="panel">' +
                    '<div class="panel-heading">' +
                    '<h3 class="panel-title">' + chart.chart_type + ' Chart</h3>' +
                    '</div>' +
                    '<div class="panel-body">' +
                    '<canvas id="chart-' + chart.id_order_chart + '" width="400" height="200"></canvas>' +
                    '</div>' +
                    '</div>';
                
                container.append(chartHtml);
                
                var ctx = document.getElementById('chart-' + chart.id_order_chart);
                if (ctx) {
                    var chartData = JSON.parse(chart.chart_data);
                    adminPsOrderChart.createAdminChart(chartData);
                }
            });
        },
        
        exportToCSV: function() {
            var customerId = $('.filter-customer').val();
            var url = window.location.href;
            
            if (customerId) {
                url += '&customer_id=' + customerId;
            }
            
            url += '&export=1';
            
            window.location.href = url;
        },
        
        showSuccess: function(message) {
            if (typeof showSuccessMessage === 'function') {
                showSuccessMessage(message);
            } else {
                alert(message);
            }
        },
        
        showError: function(message) {
            if (typeof showError === 'function') {
                showError(message);
            } else {
                alert(message);
            }
        }
    };
    
    adminPsOrderChart.init();
});

