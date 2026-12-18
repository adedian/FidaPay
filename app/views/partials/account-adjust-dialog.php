<?php /* Dialog "Atur Saldo" kas/rekening — dipakai Master Data (tab Kas & Rekening) dan Dashboard. Logika: assets/js/account-adjust.js */ ?>
<dialog class="modal" id="aj-dialog" aria-labelledby="aj-title">
    <form id="aj-form" novalidate autocomplete="off">
        <div class="modal-head">
            <span class="modal-icon" aria-hidden="true"><?= icon('wallet') ?></span>
            <h2 id="aj-title">Atur Saldo</h2>
        </div>
        <div class="modal-body">
            <div class="alert alert-danger" id="aj-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>
            <div class="aj-now"><span class="muted" id="aj-name"></span><b id="aj-saldo"></b></div>
            <div class="form-grid">
                <div class="field span-2" data-field="mode">
                    <label class="label" for="aj-mode">Cara <span class="req" aria-hidden="true">*</span></label>
                    <select class="select" id="aj-mode" name="mode">
                        <option value="atur">Atur saldo menjadi (saldo awal / koreksi)</option>
                        <option value="tambah">Tambah saldo (uang masuk non-pembayaran)</option>
                        <option value="kurang">Kurangi saldo (uang keluar / koreksi)</option>
                    </select>
                    <span class="field-error" id="aj-err-mode"></span>
                </div>
                <div class="field" data-field="amount">
                    <label class="label" for="aj-amount" id="aj-amount-label">Saldo baru <span class="req" aria-hidden="true">*</span></label>
                    <div class="input-group"><span class="affix" aria-hidden="true">Rp</span><input class="input" id="aj-amount" name="amount" data-money inputmode="numeric" placeholder="0"></div>
                    <span class="hint" id="aj-preview"></span>
                    <span class="field-error" id="aj-err-amount"></span>
                </div>
                <div class="field" data-field="date">
                    <label class="label" for="aj-date">Tanggal</label>
                    <input class="input" type="date" id="aj-date" name="date">
                    <span class="field-error" id="aj-err-date"></span>
                </div>
                <div class="field span-2" data-field="note">
                    <label class="label" for="aj-note">Catatan</label>
                    <input class="input" id="aj-note" name="note" maxlength="150" placeholder="Mis. Saldo awal kas per 1 Januari">
                    <span class="field-error" id="aj-err-note"></span>
                </div>
            </div>
            <div class="aj-hist" id="aj-hist" hidden>
                <h3>Riwayat penyesuaian</h3>
                <ul id="aj-hist-list"></ul>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" id="aj-cancel">Tutup</button>
            <button type="submit" class="btn btn-primary" id="aj-save">Simpan Saldo</button>
        </div>
    </form>
</dialog>
