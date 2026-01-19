<nav class="navbar navbar-expand-lg navbar-light bg-light mb-4">
  <div class="container-fluid">
    <a class="navbar-brand" href="/custom_php_mvc/public/">Custom PHP MVC</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <?php
        $schemasDir = __DIR__ . '/../../../database/schemas';
        $accessModules = isset($_SESSION['accessrights']) ? array_keys($_SESSION['accessrights']) : [];
        foreach (glob($schemasDir . '/*.json') as $schemaFile) {
          $schema = json_decode(file_get_contents($schemaFile), true);
          $model = isset($schema['table']) ? $schema['table'] : basename($schemaFile, '.schema.json');
          // Use caption or title if available, fallback to ucfirst($model)
          $title = isset($schema['caption']) ? $schema['caption'] : (isset($schema['title']) ? $schema['title'] : ucfirst($model));
          if (empty($accessModules) || in_array($title, $accessModules) || in_array($model, $accessModules)) {
            echo '<li class="nav-item"><a class="nav-link" href="?model=' . htmlspecialchars($model) . '">' . htmlspecialchars($title) . '</a></li>';
          }
        }
        ?>
      </ul>
      <ul class="navbar-nav">
        <?php if (!empty($_SESSION['user'])): ?>
          <li class="nav-item">
            <span class="navbar-text me-2">Logged in as <strong><?= htmlspecialchars($_SESSION['user']['username']) ?></strong></span>
          </li>
          <li class="nav-item">
            <a href="?action=logout" class="btn btn-outline-secondary btn-sm">Logout</a>
          </li>
        <?php else: ?>
          <li class="nav-item">
            <a href="?action=login" class="btn btn-outline-primary btn-sm">Login</a>
          </li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>
