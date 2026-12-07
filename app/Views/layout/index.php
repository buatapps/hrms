<!DOCTYPE html>
<html lang="en">
<?= $this->include('layout/header'); ?>

<body>

    <!-- Begin page -->
    <div class="wrapper">
        <?= $this->include('layout/topbar'); ?>
        <?php
        $sidebars = [
            'superadmin'    => 'leftsidebar',
            'admin-hr'      => 'leftsidebaradminhr',
            'admin-ga'      => 'leftsidebaradminga',
            'admin-ga-it'   => 'leftsidebaradmingait',
            'admin'         => 'leftsidebaradmin',
            'Japan'         => 'leftsidebarjapan',
            'assisten-manager' => 'leftsidebarassistenmanager',
            'senior-manager' => 'leftsidebarseniormanager',
        ];

        // ambil sidebar pertama yang cocok dengan role user
        $sidebarToInclude = '';
        foreach ($sidebars as $group => $sidebar) {
            if (in_groups($group)) {
                $sidebarToInclude = $sidebar;
                break;
            }
        }

        // include sidebar
        if ($sidebarToInclude) {
            echo $this->include("layout/$sidebarToInclude");
        }
        ?>

        <!-- ============================================================== -->
        <!-- Start Page Content here -->
        <!-- ============================================================== -->

        <div class="content-page">
            <div class="content">

                <?= $this->renderSection('content'); ?>

            </div>
            <!-- content -->

            <!-- Footer Start -->
            <footer class="footer">
                <div class="container-fluid">
                    <div class="row">
                        <div class="col-xl-6 col-sm-12">
                            <script>
                                document.write(new Date().getFullYear())
                            </script> © HRMS - Namicoh
                        </div>
                    </div>
                </div>
            </footer>
            <!-- end Footer -->

        </div>

        <!-- ============================================================== -->
        <!-- End Page content -->
        <!-- ============================================================== -->

    </div>
    <!-- END wrapper -->

    <!-- Global Loading Overlay -->
    <div id="globalLoadingOverlay" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.5); z-index: 9999; justify-content: center; align-items: center;">
        <div style="text-align: center;">
            <div class="spinner-border text-light" role="status" style="width: 3rem; height: 3rem;">
                <span class="sr-only">Loading...</span>
            </div>
            <div style="color: white; margin-top: 15px; font-size: 16px;">Sedang memuat data...</div>
        </div>
    </div>

    <script>
        // Safety net: never let the overlay stay visible forever, even when a
        // request hangs or a submit is cancelled by JavaScript.
        var loadingSafetyTimer = null;
        var LOADING_SAFETY_MS = 20000;

        function showLoading() {
            const overlay = document.getElementById('globalLoadingOverlay');
            if (!overlay) {
                return;
            }

            overlay.style.display = 'flex';

            clearTimeout(loadingSafetyTimer);
            loadingSafetyTimer = setTimeout(hideLoading, LOADING_SAFETY_MS);
        }

        function hideLoading() {
            const overlay = document.getElementById('globalLoadingOverlay');
            if (overlay) {
                overlay.style.display = 'none';
            }

            clearTimeout(loadingSafetyTimer);
            loadingSafetyTimer = null;
        }

        // Only show the overlay for real form submissions. Showing it on every
        // submit-button click caused it to stick whenever a form was cancelled
        // (e.g. a confirmation dialog) or blocked by validation.
        // Forms that handle their own confirmation can use class="no-loading".
        document.addEventListener('submit', function(e) {
            if (!e.target.classList.contains('no-loading') && e.target.id !== 'form-approve') {
                showLoading();
            }
        });

        // Opt-in overlay for buttons/links that explicitly ask for it.
        document.addEventListener('click', function(e) {
            if (e.target.closest('[data-loading]')) {
                showLoading();
            }
        });

        // Hide loading when page fully loaded or restored from bfcache.
        window.addEventListener('load', hideLoading);
        window.addEventListener('pageshow', hideLoading);

        // Hide loading if there's an error
        window.addEventListener('error', hideLoading);

        // For AJAX requests (if using jQuery)
        if (typeof jQuery !== 'undefined') {
            $(document).ajaxStart(function() {
                showLoading();
            });
            $(document).ajaxStop(function() {
                hideLoading();
            });
            $(document).ajaxError(function() {
                hideLoading();
            });
        }

        // Note: window.fetch is intentionally NOT wrapped anymore. Wrapping
        // every fetch meant the overlay stayed visible when a background
        // request hung, even though the user had not started any transaction.
    </script>

    <?php if (function_exists('logged_in') && logged_in()): ?>
        <script>
            window.HRMS_SLOW_LOG_URL = '<?= base_url('diagnostics/client-slow'); ?>';
        </script>
        <script src="<?= base_url(); ?>assets/js/slow-monitor.js"></script>
    <?php endif; ?>

    <?= $this->include('layout/footerscript'); ?>

</body>

</html>