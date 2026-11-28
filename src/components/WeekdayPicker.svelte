<script>
  import { ALL_DAYS, countReadingDays, nthReadingDate, addDays, shortDate } from '../lib/dates.js';

  let { weekdays = $bindable(ALL_DAYS), pace = $bindable('fit'), start, planDays } = $props();

  const PRESETS = [[127, '매일'], [126, '주일 쉬기'], [62, '평일만']];
  const toggle = (i) => {
    const next = weekdays ^ (1 << i);
    if (next) weekdays = next; // 하루는 남겨 둔다
  };
  const fitDays = $derived(weekdays === ALL_DAYS ? planDays : Math.max(1, countReadingDays(start, planDays, weekdays)));
  const readDays = $derived(pace === 'fit' ? fitDays : planDays);
  const end = $derived(pace === 'fit' && weekdays !== ALL_DAYS ? addDays(start, planDays - 1) : nthReadingDate(start, weekdays, planDays));
  const more = $derived(Math.round((planDays / fitDays - 1) * 100));
</script>

<fieldset class="wd">
  <legend>읽는 요일</legend>
  <div class="wd-days">
    {#each '일월화수목금토' as w, i}
      <button type="button" class:on={weekdays & (1 << i)} aria-pressed={(weekdays & (1 << i)) !== 0} aria-label="{w}요일" onclick={() => toggle(i)}>{w}</button>
    {/each}
  </div>
  <div class="seg">
    {#each PRESETS as [mask, label]}
      <button type="button" class:on={weekdays === mask} onclick={() => (weekdays = mask)}>{label}</button>
    {/each}
  </div>
  {#if weekdays !== ALL_DAYS}
    <label class="radio"><input type="radio" value="fit" bind:group={pace} />
      <span><b>기간은 그대로</b> 읽는 날에 분량을 나눕니다{more > 0 ? ` (하루 약 ${more}% 많아져요)` : ''}</span></label>
    <label class="radio"><input type="radio" value="keep" bind:group={pace} />
      <span><b>하루 분량은 그대로</b> 마치는 날이 뒤로 갑니다</span></label>
  {/if}
  <p class="wd-sum">읽는 날 {readDays}일 · 마치는 날 {end.slice(0, 4)}년 {shortDate(end)}요일</p>
</fieldset>
