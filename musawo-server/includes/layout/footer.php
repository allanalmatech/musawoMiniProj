<?php
/**
 * Musawo dashboard layout - bottom of every page.
 *
 * Optional, set before including:
 *   $pageData    (array)   exposed to JavaScript as window.MUSAWO
 *   $pageScripts (array)   extra script files under /assets/js, e.g. ['board.js']
 */
$bare = $bare ?? false;
$authSplit = $bare && ($authSplit ?? false);
$pageData = $pageData ?? [];
$pageScripts = $pageScripts ?? [];
$cdn = 'https://cdn.jsdelivr.net/npm';
?>
<?php if ($authSplit): ?>
            <p class="text-muted small mt-4 mb-0">Musawo &middot; Mbarara University of Science and Technology</p>
        </div>
    </main>
</div>
<?php elseif ($bare): ?>
    <p class="text-center text-muted small mt-4 mb-0">Musawo &middot; Mbarara University of Science and Technology</p>
</main>
<?php else: ?>
    </main>
</div>
<?php endif; ?>
<script nonce="<?= e(csp_nonce()) ?>">window.MUSAWO = <?= json_encode($pageData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="<?= $cdn ?>/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($useCharts ?? false): ?>
<script src="<?= $cdn ?>/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<?php endif; ?>
<?php if ($useMap ?? false): ?>
<script src="<?= $cdn ?>/leaflet@1.9.4/dist/leaflet.js"></script>
<?php endif; ?>
<script src="<?= e(url('/assets/js/app.js')) ?>"></script>
<?php foreach ($pageScripts as $pageScript): ?>
<script src="<?= e(url('/assets/js/' . $pageScript)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
