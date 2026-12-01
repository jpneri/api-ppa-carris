			</div>
		</div>
		<!-- End Content -->

		<div class="footer">
			<div class="copyright">
				<p>Copyright © <?= date('Y') ?> Carris. Todos os direitos reservados. — PPA Admin</p>
			</div>
		</div>
	</div>
	<!-- End main-wrapper -->

	<script>
	  window.PPA_ADMIN = {
	    apiBase: <?= json_encode($api_admin_base) ?>,
	    basePath: <?= json_encode($base_path) ?>,
	    assetsBase: <?= json_encode($assets_base) ?>,
	    page: <?= json_encode($page ?? '') ?>
	  };
	</script>
	<script src="<?= htmlspecialchars($assets_base) ?>/vendor/jquery/dist/jquery.min.js"></script>
	<script src="<?= htmlspecialchars($assets_base) ?>/vendor/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
	<script src="<?= htmlspecialchars($assets_base) ?>/vendor/bootstrap-select/dist/js/bootstrap-select.min.js"></script>
	<script src="<?= htmlspecialchars($assets_base) ?>/vendor/metismenu/dist/metisMenu.min.js"></script>
	<script src="<?= htmlspecialchars($assets_base) ?>/vendor/apexcharts/dist/apexcharts.min.js"></script>
	<script src="<?= htmlspecialchars($assets_base) ?>/vendor/sweetalert2/dist/sweetalert2.min.js"></script>
	<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
	<script src="<?= htmlspecialchars($assets_base) ?>/js/custom.js"></script>
	<script src="<?= htmlspecialchars($assets_base) ?>/js/deznav-init.js"></script>
	<script src="<?= htmlspecialchars($assets_base) ?>/js/admin-api.js"></script>
	<script src="<?= htmlspecialchars($assets_base) ?>/js/admin-app.js"></script>
	<script>
	$(function () {
		function toggleLogos() {
			var isMinimized = $('.deznav').hasClass('mm-collapse') ||
				$('#main-wrapper').hasClass('menu-toggle') ||
				$('body').attr('data-sidebar-style') === 'mini';
			if (isMinimized) {
				$('.brand-logo .logo-abbr').show();
				$('.brand-logo .brand-title').hide();
			} else {
				$('.brand-logo .logo-abbr').hide();
				$('.brand-logo .brand-title').show();
			}
		}
		toggleLogos();
		$('.nav-control .hamburger').on('click', function () {
			setTimeout(toggleLogos, 200);
		});
		$(window).on('resize', toggleLogos);
	});
	</script>
