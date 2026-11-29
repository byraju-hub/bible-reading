<script>
  import { get } from '../../lib/api.js';
  import { addDays, weekday, isReadingDate } from '../../lib/dates.js';
  import Buddy from '../../components/Buddy.svelte';
  import Fruit from '../../components/Fruit.svelte';
  import Icon from '../../components/Icon.svelte';

  let month = $state('');
  let data = $state(null);
  let error = $state('');

  $effect(() => {
    const m = month;
    get('/game/streak', m ? { m } : undefined)
      .then((r) => { if (m === month) { data = r; error = ''; } })
      .catch((e) => (error = e.message));
  });

  const cells = $derived.by(() => {
    if (!data) return [];
    const first = `${data.month}-01`;
    const out = Array(weekday(first)).fill(null);
    for (let d = first; d.startsWith(data.month); d = addDays(d, 1)) out.push(d);
    return out;
  });
  const move = (step) => {
    const [y, m] = data.month.split('-').map(Number);
    month = new Date(Date.UTC(y, m - 1 + step, 1)).toISOString().slice(0, 7);
  };
</script>

{#if error}
  <p class="msg err">{error}</p>
{:else if !data}
  <p class="muted">불러오는 중…</p>
{:else}
  <div class="flamebig">
    <div><span class="flame" aria-hidden="true"></span><b>{data.streak}</b><span>일 연속</span></div>
    <Buddy mood={!data.streak ? 'cry' : data.streak >= data.bonus_every ? 'crown' : 'point'} size={150} />
  </div>
  <p class="bubble">
    {#if !data.streak}오늘 한 장부터 다시 시작해요
    {:else}{data.streak}일 연속! 보너스 열매까지 {data.next_bonus}일{/if}
  </p>
  <section class="gcard">
    <div class="cal-head">
      <button class="icbtn" aria-label="이전 달" onclick={() => move(-1)}><Icon name="back" size={20} /></button>
      <b>{data.month.slice(0, 4)}년 {Number(data.month.slice(5))}월</b>
      <button class="icbtn" aria-label="다음 달" disabled={data.month >= data.today.slice(0, 7)} onclick={() => move(1)}><Icon name="next" size={20} /></button>
    </div>
    <div class="gcal">
      {#each '일월화수목금토' as w}<span class="wd-name">{w}</span>{/each}
      {#each cells as d}
        {#if !d}<span></span>
        {:else}
          {@const read = d in data.days}
          {@const rest = !isReadingDate(d, data.weekdays)}
          <span class="day" class:read class:rest class:today={d === data.today} aria-label="{Number(d.slice(8))}일{read ? ' 읽음' : rest ? ' 쉬는 날' : ''}">
            {#if read && data.days[d] !== null}<Fruit id={data.days[d]} size={28} />
            {:else if rest && !read}쉼
            {:else}{Number(d.slice(8))}{/if}
          </span>
        {/if}
      {/each}
    </div>
    <p class="fine">가장 긴 기록 {data.longest}일. 읽은 날은 색이 칠해지고, 쉬는 요일은 건너뛰어도 연속 기록이 이어져요.</p>
  </section>
  <section class="gcard">
    <div class="spread"><b>다음 보너스까지</b><span>{data.next_bonus}일</span></div>
    <div class="gbar"><i style="width:{((data.bonus_every - data.next_bonus) / data.bonus_every) * 100}%"></i></div>
  </section>
{/if}
