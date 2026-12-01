<!DOCTYPE html>
<html lang="pt">
<head>
	<title><?= htmlspecialchars($title ?? 'PPA Admin — Carris') ?></title>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="robots" content="noindex, nofollow">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<link rel="shortcut icon" type="image/png" href="<?= htmlspecialchars($assets_base) ?>/images/favicon.png">
	<script>window.BASE_PATH = <?= json_encode(($base_path ?: '') . '/') ?>;</script>
	<link href="<?= htmlspecialchars($assets_base) ?>/vendor/metismenu/dist/metisMenu.min.css" rel="stylesheet">
	<link href="<?= htmlspecialchars($assets_base) ?>/vendor/bootstrap-select/dist/css/bootstrap-select.min.css" rel="stylesheet">
	<link href="<?= htmlspecialchars($assets_base) ?>/css/plugins.css" rel="stylesheet">
	<link href="<?= htmlspecialchars($assets_base) ?>/css/style.css" rel="stylesheet">
	<link href="<?= htmlspecialchars($assets_base) ?>/css/custom-fixes.css" rel="stylesheet">
	<link href="<?= htmlspecialchars($assets_base) ?>/css/carris-pattern.css" rel="stylesheet">
	<link href="<?= htmlspecialchars($assets_base) ?>/css/admin-app.css" rel="stylesheet">
	<link href="<?= htmlspecialchars($assets_base) ?>/vendor/sweetalert2/dist/sweetalert2.min.css" rel="stylesheet">
	<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
</head>
<body>
	<div id="main-wrapper">
		<!-- Nav Header (logo + hamburger) -->
		<div class="nav-header">
			<a href="<?= htmlspecialchars($base_path) ?>/admin/dashboard" class="brand-logo" aria-label="Brand Logo">
				<img src="<?= htmlspecialchars($assets_base) ?>/images/logo-carris.svg" alt="Carris" class="logo-abbr" width="39" height="23">
				<img src="<?= htmlspecialchars($assets_base) ?>/images/logo-carris.svg" alt="Carris" class="brand-title" width="120" height="30">
			</a>
			<div class="nav-control">
				<div class="hamburger">
					<span class="line"></span>
					<span class="line"></span>
					<span class="line"></span>
				</div>
				<svg class="sidebar-arrow" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none">
					<path d="M7.5 5L12.5 10L7.5 15" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
			</div>
		</div>

		<!-- Sidebar -->
		<div class="deznav">
			<div class="deznav-scroll mm-active" style="display:flex;flex-direction:column;height:100%;">
				<ul class="metismenu mm-show" id="menu" style="flex:1;">
					<li class="menu-title">MENU</li>
					<li class="<?= ($page ?? '') === 'dashboard' ? 'mm-active' : '' ?>">
						<a href="<?= htmlspecialchars($base_path) ?>/admin/dashboard" aria-expanded="false">
							<div class="menu-icon">
								<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none">
									<path d="M7.5 17.5V12.5C7.5 12.058 7.67559 11.634 7.98816 11.3215C8.30072 11.0089 8.72464 10.8333 9.16667 10.8333H10.8333C11.2754 10.8333 11.6993 11.0089 12.0118 11.3215C12.3244 11.634 12.5 12.058 12.5 12.5V17.5M4.16667 10H2.5L10 2.5L17.5 10H15.8333V15.8333C15.8333 16.2754 15.6577 16.6993 15.3452 17.0118C15.0326 17.3244 14.6087 17.5 14.1667 17.5H5.83333C5.39131 17.5 4.96738 17.3244 4.65482 17.0118C4.34226 16.6993 4.16667 16.2754 4.16667 15.8333V10Z" stroke="black" stroke-linecap="round" stroke-linejoin="round"/>
								</svg>
							</div>
							<span class="nav-text">Visão Geral</span>
						</a>
					</li>

					<li class="menu-title only-super">LOCAIS</li>
					<li class="only-super <?= ($page ?? '') === 'estabelecimentos' ? 'mm-active' : '' ?>">
						<a href="<?= htmlspecialchars($base_path) ?>/admin/estabelecimentos" aria-expanded="false">
							<div class="menu-icon">
								<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none">
									<path d="M3.333 7.5V15.833h13.334V7.5M2.5 7.5h15M6.667 7.5V4.167h6.666V7.5M7.5 11.667h5" stroke="black" stroke-linecap="round" stroke-linejoin="round"/>
								</svg>
							</div>
							<span class="nav-text">Estabelecimentos</span>
						</a>
					</li>
					<li class="<?= ($page ?? '') === 'pontos-interesse' ? 'mm-active' : '' ?>">
						<a href="<?= htmlspecialchars($base_path) ?>/admin/pontos-interesse" aria-expanded="false">
							<div class="menu-icon">
								<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none">
									<path d="M10 10.833a2.083 2.083 0 1 0 0-4.166 2.083 2.083 0 0 0 0 4.166Z" stroke="black" stroke-linecap="round" stroke-linejoin="round"/>
									<path d="M10 17.5c3.333-3.056 5-5.694 5-7.917a5 5 0 1 0-10 0c0 2.223 1.667 4.861 5 7.917Z" stroke="black" stroke-linecap="round" stroke-linejoin="round"/>
								</svg>
							</div>
							<span class="nav-text">Pontos de Interesse</span>
						</a>
					</li>

					<li class="menu-title only-super">CONTAS</li>
					<li class="only-super <?= ($page ?? '') === 'administradores' ? 'mm-active' : '' ?>">
						<a href="<?= htmlspecialchars($base_path) ?>/admin/administradores" aria-expanded="false">
							<div class="menu-icon">
								<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none">
									<path d="M10 10.833a3.333 3.333 0 1 0 0-6.666 3.333 3.333 0 0 0 0 6.666ZM3.333 16.25a5.833 5.833 0 0 1 13.334 0" stroke="black" stroke-linecap="round" stroke-linejoin="round"/>
									<path d="M14.583 7.5l1.25 1.25L18.333 6.25" stroke="black" stroke-linecap="round" stroke-linejoin="round"/>
								</svg>
							</div>
							<span class="nav-text">Administradores</span>
						</a>
					</li>
					<li class="only-super <?= ($page ?? '') === 'gerentes' ? 'mm-active' : '' ?>">
						<a href="<?= htmlspecialchars($base_path) ?>/admin/gerentes" aria-expanded="false">
							<div class="menu-icon">
								<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none">
									<path d="M5 17.5v-1.667c0-.884.351-1.732.976-2.357A3.333 3.333 0 0 1 8.333 12.5h3.334c.884 0 1.732.351 2.357.976s.976 1.473.976 2.357V17.5M6.667 5.833a3.333 3.333 0 1 0 6.666 0 3.333 3.333 0 0 0-6.666 0Z" stroke="black" stroke-linecap="round" stroke-linejoin="round"/>
								</svg>
							</div>
							<span class="nav-text">Gerentes</span>
						</a>
					</li>
					<li class="only-super <?= ($page ?? '') === 'contas-municipio' ? 'mm-active' : '' ?>">
						<a href="<?= htmlspecialchars($base_path) ?>/admin/contas-municipio" aria-expanded="false">
							<div class="menu-icon">
								<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none">
									<path d="M3.333 17.5V6.667L10 2.5l6.667 4.167V17.5M7.5 17.5v-5h5v5" stroke="black" stroke-linecap="round" stroke-linejoin="round"/>
								</svg>
							</div>
							<span class="nav-text">Contas de Municípios</span>
						</a>
					</li>

					<li class="menu-title only-super">DADOS</li>
					<li class="only-super <?= ($page ?? '') === 'estatisticas' ? 'mm-active' : '' ?>">
						<a href="<?= htmlspecialchars($base_path) ?>/admin/estatisticas/utilizadores" aria-expanded="false">
							<div class="menu-icon">
								<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none">
									<path d="M3.333 16.667V10M10 16.667V3.333M16.667 16.667V8.333" stroke="black" stroke-linecap="round" stroke-linejoin="round"/>
								</svg>
							</div>
							<span class="nav-text">Estatísticas</span>
						</a>
					</li>
				</ul>
			</div>
		</div>

		<!-- Header -->
		<div class="header">
			<div class="header-content">
				<nav class="navbar navbar-expand">
					<div class="collapse navbar-collapse justify-content-end">
						<ul class="navbar-nav header-right">
							<li class="nav-item">
								<button type="button" class="nav-link header-logout-btn" id="btn-logout">Logout</button>
							</li>
							<li class="nav-item header-separator">
								<div class="header-separator-line"></div>
							</li>
							<li class="nav-item">
								<div class="header-profile">
									<div class="header-avatar"></div>
									<div class="header-user-info">
										<div class="header-user-name" id="admin-user-name">Admin</div>
										<div class="header-user-email" id="admin-user-label"></div>
									</div>
								</div>
							</li>
						</ul>
					</div>
				</nav>
			</div>
		</div>

		<!-- Content -->
		<div class="content-body">
			<div class="container-fluid">
