<script>
  import { addDays, diffDays, monthDay, weekdayName } from '../lib/dates.js';
  import { go } from '../lib/router.svelte.js';
  import Icon from './Icon.svelte';

  let { date, today } = $props();
  const NEAR = { '-2': '그제', '-1': '어제', 0: '오늘', 1: '내일', 2: '모레' };
  const days = $derived([-2, -1, 0, 1, 2].map((i) => addDays(date, i)));
  const pick = (d) => go(d === today ? '#/' : `#/?date=${d}`, true);
</script>

<nav class="dates" aria-label="날짜 고르기">
  <button class="icbtn" aria-label="하루 전" onclick={() => pick(addDays(date, -1))}><Icon name="back" size={20} /></button>
  <div class="dates-list">
    {#each days as d (d)}
      <button class="date" class:on={d === date} class:now={d === today} aria-current={d === date ? 'date' : undefined}
        aria-label="{monthDay(d)} {weekdayName(d)}요일" onclick={() => pick(d)}>
        <span>{NEAR[diffDays(today, d)] ?? weekdayName(d)}</span>
        <b>{Number(d.slice(8))}</b>
      </button>
    {/each}
  </div>
  <button class="icbtn" aria-label="하루 뒤" onclick={() => pick(addDays(date, 1))}><Icon name="next" size={20} /></button>
</nav>
<div class="dates-more">
  <label>날짜 선택 <input type="date" value={date} onchange={(e) => e.target.value && pick(e.target.value)} /></label>
  {#if date !== today}<button class="linkbtn" onclick={() => pick(today)}>오늘로 돌아가기</button>{/if}
</div>
