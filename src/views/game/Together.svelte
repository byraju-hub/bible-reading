<script>
  import { onMount } from 'svelte';
  import { get } from '../../lib/api.js';
  import { ago } from '../../lib/dates.js';
  import { app } from '../../lib/state.svelte.js';
  import { FRUITS, memberState } from '../../lib/game.js';
  import Buddy from '../../components/Buddy.svelte';
  import Fruit from '../../components/Fruit.svelte';

  let { id = 0 } = $props();
  let data = $state(null);
  let error = $state('');
  async function load(g) {
    try { data = await get('/game/together', g ? { g } : undefined); } catch (e) { error = e.message; }
  }
  onMount(() => load(id));

  const percent = $derived(data?.goal ? Math.min(100, (data.week / data.goal) * 100) : 0);
  const me = $derived(data?.members?.find((m) => m.me)?.id);
  const when = (at) => (at.endsWith('00:00:00') ? '' : ago(at, app.today));
  const send = (to, m) => `#/gift?to=${to}&m=${m}&g=${data.group.id}`;
</script>

<h1>함께 통독</h1>
{#if error}
  <p class="msg err">{error}</p>
{:else if !data}
  <p class="muted">불러오는 중…</p>
{:else if !data.group}
  <div class="moment green"><Buddy mood="wonder" size={112} /><div><p>공동 통독에 참여하면 서로 응원할 수 있어요</p><a class="mini" href="#/plans">공동 통독 보기</a></div></div>
{:else}
  {#if data.groups.length > 1}
    <div class="chips">
      {#each data.groups as g}<button class:on={g.id === data.group.id} onclick={() => load(g.id)}>{g.name}</button>{/each}
    </div>
  {/if}
  <section class="gcard">
    <div class="spread"><b>이번 주 함께 맺은 열매</b><span>{data.week} / {data.goal}</span></div>
    <div class="gbar thick"><i style="width:{percent}%"></i></div>
    <p class="fine">{data.group.name}에서 {data.members.length}명이 함께 읽고 있어요. {data.week >= data.goal ? '이번 주 목표를 채웠어요!' : `${data.goal}개가 되면 모두의 열매나무가 완성돼요.`}</p>
  </section>

  <ul class="members">
    {#each data.members as m (m.id)}
      <li>
        <i style="--h:{(m.id * 67) % 360}">{m.name.slice(-2, -1) || m.name[0]}</i>
        <span><b>{m.name}{m.me ? ' (나)' : ''}</b><small>{m.state ? `${memberState(m)} · 진도 ${m.percent}% · 연속 ${m.streak}일` : ''}</small></span>
        {#if !m.me}<a class="mini" href={send(m.id, m.state === 'finish' ? 3 : m.state === 'done' ? 1 : 0)}>선물</a>{/if}
      </li>
    {/each}
  </ul>

  <h2>최근 소식</h2>
  <ul class="feed">
    {#each data.feed as f}
      <li>
        <span>
          <b>
            {#if f.type === 'gift'}{f.name} 님이 {f.to} 님에게 {FRUITS[f.fruit].fruit} {f.qty}개를 보냈어요
            {:else if f.type === 'streak'}{f.name} 님이 {f.days}일 연속을 채웠어요
            {:else if f.type === 'finish'}{f.name} 님이 완주했어요
            {:else}{f.name} 님이 {f.days}일째 쉬고 있어요{/if}
          </b>
          <small>{when(f.at)}</small>
        </span>
        {#if f.type === 'gift'}<Fruit id={f.fruit} size={36} />
        {:else if f.user !== me}<a class="mini" href={send(f.user, f.type === 'idle' ? 0 : 3)}>{f.type === 'idle' ? '응원하기' : '축하하기'}</a>{/if}
      </li>
    {:else}
      <li><span class="muted">아직 소식이 없어요.</span></li>
    {/each}
  </ul>
  <div class="peekrow"><Buddy mood="crown" size={96} /><p class="bubble">순위 대신 다 같이 채우는 목표예요</p></div>
{/if}
