@php
    $value = static fn (string $field, mixed $default = null): mixed => old($field, $contract?->{$field} ?? $default);
@endphp
<div class="field-group">
    <label class="field-label" for="contract-title">合約名稱</label>
    <input class="field-input{{ $errors->has('title') ? ' is-invalid' : '' }}" id="contract-title" name="title" type="text" maxlength="120" value="{{ $value('title') }}" required placeholder="例：2027 年度廣告代操">
</div>
<div class="form-grid">
    <div class="field-group">
        <label class="field-label" for="contract-starts-on">開始日期</label>
        <input class="field-input{{ $errors->has('starts_on') ? ' is-invalid' : '' }}" id="contract-starts-on" name="starts_on" type="date" value="{{ old('starts_on', $contract?->starts_on?->toDateString()) }}" required>
    </div>
    <div class="field-group">
        <label class="field-label" for="contract-ends-on">結束日期（選填）</label>
        <input class="field-input{{ $errors->has('ends_on') ? ' is-invalid' : '' }}" id="contract-ends-on" name="ends_on" type="date" value="{{ old('ends_on', $contract?->ends_on?->toDateString()) }}">
    </div>
    <div class="field-group">
        <label class="field-label" for="contract-renewal-notice-days">到期前幾天提醒</label>
        <input class="field-input{{ $errors->has('renewal_notice_days') ? ' is-invalid' : '' }}" id="contract-renewal-notice-days" name="renewal_notice_days" type="number" min="1" max="365" value="{{ $value('renewal_notice_days', 30) }}" required>
    </div>
    <div class="field-group">
        <label class="field-label" for="contract-currency">幣別</label>
        <input class="field-input{{ $errors->has('currency_code') ? ' is-invalid' : '' }}" id="contract-currency" name="currency_code" type="text" maxlength="3" value="{{ $value('currency_code', 'TWD') }}">
    </div>
    <div class="field-group">
        <label class="field-label" for="contract-monthly-fee">月費（選填）</label>
        <input class="field-input{{ $errors->has('monthly_fee') ? ' is-invalid' : '' }}" id="contract-monthly-fee" name="monthly_fee" type="number" min="0" step="0.01" value="{{ $value('monthly_fee') }}">
    </div>
    <div class="field-group">
        <label class="field-label" for="contract-ad-fee">代操服務費 %（選填）</label>
        <input class="field-input{{ $errors->has('ad_management_fee_percent') ? ' is-invalid' : '' }}" id="contract-ad-fee" name="ad_management_fee_percent" type="number" min="0" max="100" step="0.01" value="{{ $value('ad_management_fee_percent') }}">
    </div>
    <div class="field-group">
        <label class="field-label" for="contract-hours">每月服務時數（選填）</label>
        <input class="field-input{{ $errors->has('monthly_service_hours') ? ' is-invalid' : '' }}" id="contract-hours" name="monthly_service_hours" type="number" min="0" step="0.5" value="{{ $value('monthly_service_hours') }}">
    </div>
    <div class="field-group">
        <label class="field-label" for="contract-reports">每月報表數量（選填）</label>
        <input class="field-input{{ $errors->has('monthly_report_count') ? ' is-invalid' : '' }}" id="contract-reports" name="monthly_report_count" type="number" min="0" max="255" value="{{ $value('monthly_report_count') }}">
    </div>
</div>
<div class="field-group">
    <label class="checkbox-label">
        <input type="checkbox" name="auto_renews" value="1" @checked(old('auto_renews', $contract?->auto_renews ?? false))>
        到期自動續約（不寄送續約提醒）
    </label>
</div>
<div class="field-group">
    <label class="field-label" for="contract-scope">服務範圍（選填）</label>
    <textarea class="field-textarea{{ $errors->has('service_scope') ? ' is-invalid' : '' }}" id="contract-scope" name="service_scope" rows="3" maxlength="5000" placeholder="例：Meta、Google Ads 代操；每月 8 篇社群貼文；月報與季度檢討">{{ $value('service_scope') }}</textarea>
</div>
<div class="field-group">
    <label class="field-label" for="contract-notes">備註（選填）</label>
    <textarea class="field-textarea{{ $errors->has('notes') ? ' is-invalid' : '' }}" id="contract-notes" name="notes" rows="2" maxlength="5000">{{ $value('notes') }}</textarea>
</div>
