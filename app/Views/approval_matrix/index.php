<?php
/** @var array $modules */
/** @var array $organisations */
/** @var array $roles */
/** @var array $users */
/** @var array $matrixEntries */
/** @var array $approvalLines */
/** @var array|null $flash */

$moduleOptions = array_map(static function ($module) {
    return [
        'value' => $module['module'],
        'label' => $module['label'],
    ];
}, $modules);
?>
<div class="container-fluid">
    <div class="row gy-3 align-items-center mb-4">
        <div class="col-lg-8">
            <div class="d-flex flex-column flex-md-row align-items-md-center gap-3">
                <div>
                    <h4 class="mb-1">Approval Matrix</h4>
                    <p class="text-muted mb-0">Define structured approval levels across modules and monitor each approval line in real time.</p>
                </div>
                <div class="ms-md-auto">
                    <span class="badge bg-dark-subtle text-dark px-3 py-2">Modules mapped: <?= count($matrixEntries) ?></span>
                </div>
            </div>
        </div>
        <div class="col-lg-4 text-lg-end">
            <div class="rounded-3 bg-gradient" style="background:linear-gradient(135deg,#141e30,#243b55);">
                <div class="p-3 text-white">
                    <div class="text-uppercase fs-xs opacity-75">Active Approvals</div>
                    <div class="fs-3 fw-semibold"><?= count(array_filter($approvalLines, static fn($row) => ($row['approval_status'] ?? '') === 'pending')) ?> pending</div>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($flash)): ?>
        <div class="alert alert-<?= htmlspecialchars($flash['type'] === 'error' ? 'danger' : 'success', ENT_QUOTES) ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($flash['message'] ?? '', ENT_QUOTES) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header border-0 bg-transparent">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <div>
                    <h5 class="card-title mb-0">Matrix Designer</h5>
                    <small class="text-muted">Assign the right approver (role or user) per module, organisation, and level.</small>
                </div>
            </div>
        </div>
        <div class="card-body">
            <div class="row g-4">
                <div class="col-lg-4">
                    <form class="p-4 rounded-4 border position-relative h-100" method="post" action="?model=approval_matrix&amp;action=store">
                        <input type="hidden" name="entity" value="matrix">
                        <div class="position-absolute top-0 end-0 translate-middle-y me-3 badge bg-primary-subtle text-primary">New Level</div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="matrix-module">Module</label>
                            <select class="form-select" id="matrix-module" name="module" required>
                                <option value="">Select module</option>
                                <?php foreach ($moduleOptions as $option): ?>
                                    <option value="<?= htmlspecialchars($option['value'], ENT_QUOTES) ?>"><?= htmlspecialchars($option['label'], ENT_QUOTES) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="matrix-org">Organisation</label>
                            <select class="form-select" id="matrix-org" name="org_id" required>
                                <option value="">Select organisation</option>
                                <?php foreach ($organisations as $org): ?>
                                    <option value="<?= (int) $org['id'] ?>"><?= htmlspecialchars($org['firm_name'] ?? ('Org #' . $org['id']), ENT_QUOTES) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="matrix-level">Level</label>
                            <input type="number" min="1" class="form-control" id="matrix-level" name="level" placeholder="1" required>
                            <small class="text-muted">Higher numbers indicate downstream approvals.</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="matrix-role">Role (optional)</label>
                            <select class="form-select" id="matrix-role" name="role_id">
                                <option value="">Link a role</option>
                                <?php foreach ($roles as $role): ?>
                                    <option value="<?= (int) $role['id'] ?>"><?= htmlspecialchars($role['name'] ?? 'Role', ENT_QUOTES) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-4">
                            <label class="form-label fw-semibold" for="matrix-user">User (optional)</label>
                            <select class="form-select" id="matrix-user" name="user_id">
                                <option value="">Link a user</option>
                                <?php foreach ($users as $user): ?>
                                    <option value="<?= (int) $user['id'] ?>"><?= htmlspecialchars($user['username'] ?? 'User', ENT_QUOTES) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted">Provide either a role, a user, or both for overrides.</small>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Save Level</button>
                    </form>
                </div>
                <div class="col-lg-8">
                    <div class="table-responsive border rounded-4 h-100" style="max-height:520px;overflow:auto;">
                        <table class="table align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Module</th>
                                    <th>Organisation</th>
                                    <th class="text-center">Level</th>
                                    <th>Approver</th>
                                    <th class="text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($matrixEntries)): ?>
                                <tr>
                                    <td colspan="5" class="text-center py-5 text-muted">No approval levels yet. Use the form to add one.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($matrixEntries as $entry): ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold text-uppercase"><?= htmlspecialchars($entry['module'], ENT_QUOTES) ?></div>
                                            <div class="text-muted fs-xs">Created <?= htmlspecialchars(date('d M Y', strtotime($entry['created'] ?? 'now')), ENT_QUOTES) ?></div>
                                        </td>
                                        <td><?= htmlspecialchars($entry['org_name'] ?? '—', ENT_QUOTES) ?></td>
                                        <td class="text-center"><span class="badge bg-secondary-subtle text-secondary">L<?= (int) $entry['level'] ?></span></td>
                                        <td>
                                            <?php if (!empty($entry['user_name'])): ?>
                                                <div class="fw-semibold">User · <?= htmlspecialchars($entry['user_name'], ENT_QUOTES) ?></div>
                                            <?php endif; ?>
                                            <?php if (!empty($entry['role_name'])): ?>
                                                <div class="text-muted">Role · <?= htmlspecialchars($entry['role_name'], ENT_QUOTES) ?></div>
                                            <?php endif; ?>
                                            <?php if (empty($entry['role_name']) && empty($entry['user_name'])): ?>
                                                <div class="text-muted">—</div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <a class="btn btn-link text-danger p-0" href="?model=approval_matrix&amp;action=delete&amp;id=<?= (int) $entry['id'] ?>&amp;entity=matrix" onclick="return confirm('Remove this approval level?');">Remove</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header border-0 bg-transparent d-flex flex-wrap align-items-center gap-2">
            <div>
                <h5 class="card-title mb-0">Approval Lines Tracker</h5>
                <small class="text-muted">Log every approval decision with status, sequence, and rejection notes.</small>
            </div>
        </div>
        <div class="card-body">
            <form class="row g-3 mb-4" method="post" action="?model=approval_matrix&amp;action=store">
                <input type="hidden" name="entity" value="line">
                <div class="col-lg-3">
                    <label class="form-label fw-semibold" for="line-module">Module</label>
                    <select class="form-select" id="line-module" name="module" required>
                        <option value="">Select module</option>
                        <?php foreach ($moduleOptions as $option): ?>
                            <option value="<?= htmlspecialchars($option['value'], ENT_QUOTES) ?>"><?= htmlspecialchars($option['label'], ENT_QUOTES) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-2">
                    <label class="form-label fw-semibold" for="line-row">Row ID</label>
                    <input type="number" min="1" class="form-control" id="line-row" name="row_id" placeholder="Record" required>
                </div>
                <div class="col-lg-2">
                    <label class="form-label fw-semibold" for="line-level">Level</label>
                    <input type="number" min="1" class="form-control" id="line-level" name="level" placeholder="Level" required>
                </div>
                <div class="col-lg-3">
                    <label class="form-label fw-semibold" for="line-user">Approver</label>
                    <select class="form-select" id="line-user" name="user_id" required>
                        <option value="">Select user</option>
                        <?php foreach ($users as $user): ?>
                            <option value="<?= (int) $user['id'] ?>"><?= htmlspecialchars($user['username'] ?? 'User', ENT_QUOTES) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-2">
                    <label class="form-label fw-semibold" for="line-status">Status</label>
                    <select class="form-select" id="line-status" name="approval_status">
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="reject">Rejected</option>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label fw-semibold" for="line-reason">Reject Reason</label>
                    <input type="text" class="form-control" id="line-reason" name="reject_reason" placeholder="Optional note">
                </div>
                <div class="col-12 text-end">
                    <button type="submit" class="btn btn-outline-primary">Log Approval Line</button>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table align-middle table-hover">
                    <thead class="table-light">
                        <tr>
                            <th>Module</th>
                            <th>Row</th>
                            <th>Level</th>
                            <th>Approver</th>
                            <th>Status</th>
                            <th>Updated</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($approvalLines)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">No approval lines recorded yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($approvalLines as $line): ?>
                            <tr>
                                <td class="text-uppercase fw-semibold"><?= htmlspecialchars($line['module'], ENT_QUOTES) ?></td>
                                <td>#<?= (int) $line['row_id'] ?></td>
                                <td><span class="badge bg-secondary-subtle text-secondary">L<?= (int) $line['level'] ?></span></td>
                                <td><?= htmlspecialchars($line['user_name'] ?? '—', ENT_QUOTES) ?></td>
                                <td>
                                    <?php
                                    $status = $line['approval_status'] ?? 'pending';
                                    $badgeClass = [
                                        'pending' => 'bg-warning-subtle text-warning',
                                        'approved' => 'bg-success-subtle text-success',
                                        'reject' => 'bg-danger-subtle text-danger'
                                    ][$status] ?? 'bg-secondary-subtle text-secondary';
                                    ?>
                                    <span class="badge <?= $badgeClass ?> text-uppercase"><?= htmlspecialchars($status, ENT_QUOTES) ?></span>
                                    <?php if (!empty($line['reject_reason'])): ?>
                                        <div class="text-muted fs-xs">Reason: <?= htmlspecialchars($line['reject_reason'], ENT_QUOTES) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars(date('d M Y H:i', strtotime($line['updated'] ?? $line['created'] ?? 'now')), ENT_QUOTES) ?></td>
                                <td class="text-end">
                                    <form class="d-flex gap-2 align-items-center" method="post" action="?model=approval_matrix&amp;action=update&amp;id=<?= (int) $line['id'] ?>">
                                        <input type="hidden" name="entity" value="line">
                                        <select class="form-select form-select-sm" name="approval_status">
                                            <option value="pending" <?= ($status === 'pending') ? 'selected' : '' ?>>Pending</option>
                                            <option value="approved" <?= ($status === 'approved') ? 'selected' : '' ?>>Approved</option>
                                            <option value="reject" <?= ($status === 'reject') ? 'selected' : '' ?>>Rejected</option>
                                        </select>
                                        <input type="text" class="form-control form-control-sm" name="reject_reason" placeholder="Reason" value="<?= htmlspecialchars($line['reject_reason'] ?? '', ENT_QUOTES) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-success">Update</button>
                                        <a class="btn btn-sm btn-link text-danger" href="?model=approval_matrix&amp;action=delete&amp;id=<?= (int) $line['id'] ?>&amp;entity=line" onclick="return confirm('Delete this approval line?');">Delete</a>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
