    </main>
</div>
</div>
<div class="toast-stack" id="toastStack" aria-live="polite" aria-atomic="false"></div>
<div class="modal-backdrop" id="confirmModal" hidden>
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="confirmTitle">
        <div class="modal-icon" id="confirmIcon"><?=adminIcon('alert')?></div>
        <h3 id="confirmTitle">Konfirmasi</h3>
        <p id="confirmText"></p>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" id="confirmCancel">Batal</button>
            <button type="button" class="btn btn-primary" id="confirmOk">Ya, lanjutkan</button>
        </div>
    </div>
</div>
<script src="assets/admin.js?v=8"></script>
<script src="assets/notif.js?v=1"></script>
</body>
</html>
<?php if (ob_get_level() > 0) ob_end_flush(); ?>
