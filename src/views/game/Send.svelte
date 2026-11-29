<script>
  import { onMount } from 'svelte';
  import { get, post } from '../../lib/api.js';
  import { toast, refreshGame } from '../../lib/state.svelte.js';
  import { route, go } from '../../lib/router.svelte.js';
  import { FRUITS, MESSAGES } from '../../lib/game.js';
  import Buddy from '../../components/Buddy.svelte';
  import Fruit from '../../components/Fruit.svelte';

  let together = $state(null);
  let basket = $state(null);
  let error = $state('');
  let to = $state(Number(route.query.to ?? 0));
  let fruit = $state(-1);
  let qty = $state(1);
  let message = $state(Number(route.query.m ?? 0));
  let busy = $state(false);

  async function load(g) {
    try {
      [together, basket] = await Promise.all([get('/game/together', g ? { g } : undefined), get('/game/basket')]);
      const others = together.members?.filter((m) => !m.me) ?? [];
      if (!others.some((m) => m.id === to)) to = 0;
      if (fruit < 0 || !basket.have[fruit]) fruit = basket.have.findIndex((n) => n > 0);
    } catch (e) { error = e.message; }
  }
  onMount(() => load(Number(route.query.g ?? 0)));

  const others = $derived(together?.members?.filter((m) => !m.me) ?? []);
  const person = $derived(others.find((m) => m.id === to));
  const max = $derived(fruit >= 0 ? basket.have[fruit] : 0);
  $effect(() => { if (qty > max) qty = Math.max(1, max); });
  const STATE = { done: '오늘 완료', wait: '아직', behind: '' };
  const stateText = (m) => (m.state === 'behind' ? `${m.behind}일 밀림` : STATE[m.state] ?? '');

  async function send() {
    busy = true;
    try {
      await post('/gift', { to, fruit, qty, message });
      toast(`${person.name} 님에게 ${FRUITS[fruit].name} 열매를 보냈어요.`);
      refreshGame();
      go('#/basket');
    } catch (e) {
      toast(e.message);
    } finally {
      busy = false;
    }
  }
</script>

<h1>열매 선물하기</h1>
{#if error}
  <p class="msg err">{error}</p>
{:else if !together || !basket}
  <p class="muted">불러오는 중…</p>
{:else if !together.group}
  <div class="moment green"><Buddy mood="wonder" size={112} /><div><p>선물은 같은 공동 통독에 함께하는 사람에게 보낼 수 있어요</p><a class="mini" href="#/plans">공동 통독 보기</a></div></div>
{:else}
  {#if together.groups.length > 1}
    <div class="chips">
      {#each together.groups as g}<button class:on={g.id === together.group.id} onclick={() => load(g.id)}>{g.name}</button>{/each}
    </div>
  {/if}
  <h2>함께 읽는 사람</h2>
  {#if others.length}
    <div class="people">
      {#each others as m (m.id)}
        <button class="person" class:on={to === m.id} aria-pressed={to === m.id} onclick={() => (to = m.id)}>
          <i style="--h:{(m.id * 67) % 360}">{m.name.slice(-2, -1) || m.name[0]}</i><b>{m.name}</b><small>{stateText(m)}</small>
        </button>
      {/each}
    </div>
  {:else}
    <p class="muted">아직 함께하는 사람이 없어요.</p>
  {/if}
  <h2>어떤 열매를 보낼까요</h2>
  {#if basket.total}
    <div class="picks">
      {#each FRUITS as f, i}
        {#if basket.have[i]}
          <button class:on={fruit === i} aria-pressed={fruit === i} aria-label="{f.name} 열매 {basket.have[i]}개" onclick={() => (fruit = i)}>
            <Fruit id={i} size={44} /><small>{f.name} {basket.have[i]}</small>
          </button>
        {/if}
      {/each}
    </div>
    <div class="stepper">
      <button aria-label="하나 빼기" disabled={qty <= 1} onclick={() => qty--}>−</button>
      <b aria-live="polite">{qty}개</b>
      <button aria-label="하나 더하기" disabled={qty >= max} onclick={() => qty++}>+</button>
    </div>
  {:else}
    <p class="muted">아직 열매가 없어요. 오늘 분량을 마치면 받아요.</p>
  {/if}
  <h2>응원 한마디</h2>
  <div class="words">
    {#each MESSAGES as w, i}<button class:on={message === i} aria-pressed={message === i} onclick={() => (message = i)}>{w}</button>{/each}
  </div>
  <div class="peekrow">
    <Buddy mood="love" size={96} />
    <p class="bubble">{person && fruit >= 0 ? `${person.name} 님에게 ${FRUITS[fruit].name} 열매를 보내요` : '받을 사람과 열매를 골라 주세요'}</p>
  </div>
  <button class="gbtn pink" disabled={busy || !person || fruit < 0 || !max} onclick={send}>선물 보내기</button>
{/if}
