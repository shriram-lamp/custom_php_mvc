<?php
$config = include __DIR__ . '/../../config/config.php';
$baseUrl = $config['app']['base_url'] ?? '/';
$normalizedBase = '/' . trim($baseUrl, '/');
if ($normalizedBase === '//') {
  $normalizedBase = '/';
}
$publicRoot = rtrim($normalizedBase, '/');
if ($publicRoot === '') {
  $publicRoot = '/';
}
$rootGuess = $publicRoot === '/' ? '/' : dirname($publicRoot);
$appRoot = rtrim($rootGuess, '/') . '/';
if ($appRoot === '//') {
  $appRoot = '/';
}
$templateAssets = $appRoot . 'admin-ui-template/assets/';
$oldUsername = isset($_POST['username']) ? htmlspecialchars($_POST['username'], ENT_QUOTES) : '';
?>

<section class="auth-page-wrapper py-5 position-relative d-flex align-items-center justify-content-center min-vh-100 bg-body">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-xl-11">
        <div class="card border-0 shadow-sm mb-0">
          <div class="row g-0 align-items-center">
            <div class="col-lg-5 d-none d-lg-block">
              <div class="card auth-card h-100 border-0 shadow-none text-white bg-secondary">
                <div class="card-body py-5 d-flex flex-column justify-content-between">
                  <div class="text-center px-3">
                    <p class="badge bg-light text-secondary rounded-pill px-3 py-1 mb-3">Transport ERP</p>
                    <h3 class="fw-semibold text-white">Welcome to Trinity Logistics Portal</h3>
                    <p class="opacity-75 mb-0">Track operations, approvals, and vendor activity in one secure place.</p>
                  </div>
                  <div class="auth-effect-main my-5 position-relative rounded-circle d-flex align-items-center justify-content-center mx-auto">
                    <div class="effect-circle-1 mx-auto rounded-circle d-flex align-items-center justify-content-center">
                      <div class="effect-circle-2 mx-auto rounded-circle d-flex align-items-center justify-content-center">
                        <div class="effect-circle-3 rounded-circle text-white fs-4xl d-flex align-items-center justify-content-center text-center px-4">
                          Custom&nbsp;PHP&nbsp;MVC
                        </div>
                      </div>
                    </div>
                    <ul class="auth-user-list list-unstyled">
                      <?php foreach (range(1, 5) as $idx): ?>
                        <li>
                          <div class="avatar-sm d-inline-block">
                            <div class="avatar-title bg-white shadow-lg rounded-circle overflow-hidden">
                              <img src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>images/users/avatar-<?= $idx ?>.jpg" alt="Member <?= $idx ?>" class="img-fluid">
                            </div>
                          </div>
                        </li>
                      <?php endforeach; ?>
                    </ul>
                  </div>
                  <div class="text-center">
                    <p class="mb-0 opacity-75">&copy; <script>document.write(new Date().getFullYear())</script> Trinity Logistics.</p>
                  </div>
                </div>
              </div>
            </div>
            <div class="col-lg-7">
              <div class="card border-0 shadow-none mb-0">
                <div class="card-body p-sm-5 p-4">
                  <div class="text-center mt-3">
                    <h5 class="fs-3xl">Sign in</h5>
                    <p class="text-muted mb-4">Enter your credentials to access the console.</p>
                  </div>
                  <?php if (!empty($error)): ?>
                    <div class="alert alert-danger" role="alert">
                      <?= htmlspecialchars($error) ?>
                    </div>
                  <?php endif; ?>
                  <form method="post" action="?action=login" class="mt-4">
                    <div class="mb-3">
                      <label for="username" class="form-label">Username <span class="text-danger">*</span></label>
                      <input type="text" class="form-control" id="username" name="username" placeholder="Enter username" value="<?= $oldUsername ?>" required>
                    </div>
                    <div class="mb-3">
                      <div class="d-flex justify-content-between align-items-center">
                        <label for="password-input" class="form-label mb-0">Password <span class="text-danger">*</span></label>
                        <a href="javascript:void(0);" class="fs-sm text-muted">Forgot password?</a>
                      </div>
                      <div class="position-relative auth-pass-inputgroup">
                        <input type="password" class="form-control pe-5 password-input" id="password-input" name="password" placeholder="Enter password" required>
                        <button class="btn btn-link text-decoration-none text-muted position-absolute end-0 top-0 shadow-none" type="button" id="password-addon" aria-label="Show password">
                          <i class="ri-eye-fill align-middle"></i>
                        </button>
                      </div>
                    </div>
                    <div class="form-check mb-3">
                      <input class="form-check-input" type="checkbox" value="1" id="remember">
                      <label class="form-check-label" for="remember">Remember me</label>
                    </div>
                    <div class="d-grid">
                      <button type="submit" class="btn btn-primary">Login</button>
                    </div>
                  </form>
                  <div class="mt-4 pt-3 text-center">
                    <p class="text-muted mb-0">Need help? Contact your system administrator.</p>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var toggle = document.getElementById('password-addon');
  var input = document.getElementById('password-input');
  if (!toggle || !input) {
    return;
  }
  toggle.addEventListener('click', function () {
    var isPassword = input.getAttribute('type') === 'password';
    input.setAttribute('type', isPassword ? 'text' : 'password');
    var icon = toggle.querySelector('i');
    if (icon) {
      icon.classList.toggle('ri-eye-fill', !isPassword);
      icon.classList.toggle('ri-eye-off-fill', isPassword);
    }
  });
});
</script>
