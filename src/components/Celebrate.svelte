<script>
  import { onMount } from 'svelte';
  import { prefs } from '../lib/state.svelte.js';
  import { FRUITS, chime } from '../lib/game.js';
  import Buddy from './Buddy.svelte';
  import Fruit from './Fruit.svelte';
  import Modal from './Modal.svelte';

  // reward: 서버의 읽음 응답(earned, capped, collected, streak, tokens)
  let { reward, title, chapters = 0, next, onclose } = $props();
  const mood = $derived(reward.collected || reward.earned.some((x) => x.kind === 'bonus') ? 'crown' : 'rocket');
  const COLORS = ['#ff5c7a', '#ffc933', '#3fae52', '#4aa8ff', '#8457c9', '#ff9f1c'];
  const confetti = Array.from({ length: 26 }, (_, i) => ({
    x: (i * 37) % 100, d: (i % 7) * 90, c: COLORS[i % COLORS.length], r: (i * 53) % 90 - 45,
  }));
  onMount(() => { if (prefs().sound) chime(); });
</script>

<Modal label={title} {onclose} tone="sunny">
  {#if prefs().celebrate}
    <div class="confetti" aria-hidden="true">
      {#each confetti as p}<i style="left:{p.x}%;animation-delay:{p.d}ms;background:{p.c};--r:{p.r}deg"></i>{/each}
    </div>
  {/if}
  <div class="pop-body">
    <div class:pop-in={prefs().celebrate}><Buddy {mood} size={200} /></div>
    <h2>{title}</h2>
    {#each reward.earned as x}
      <div class="reward">
        <Fruit id={x.fruit} size={60} />
        <div><b>{FRUITS[x.fruit].name} 열매 +1</b><span>{x.kind === 'bonus' ? `${reward.streak}일 연속 보너스` : x.kind === 'early' ? '오후 2시 전에 읽은 덤' : `${FRUITS[x.fruit].fruit}를 담았어요`}</span></div>
      </div>
    {/each}
    {#if reward.collected}<p class="lead">아홉 가지 성령의 열매를 모두 모았어요!</p>{/if}
    {#if reward.capped}<p class="lead">오늘 받을 수 있는 열매를 모두 받았어요.</p>{/if}
    <div class="gstats">
      {#if chapters}<div><b>{chapters}</b><span>읽은 곳</span></div>{/if}
      <div><b>{reward.streak}</b><span>일 연속</span></div>
      <div><b>{reward.tokens}</b><span>가진 열매</span></div>
    </div>
    <a class="gbtn" href={next} onclick={onclose}>계속하기</a>
    <a class="plainlink" href="#/gift" onclick={onclose}>열매 선물하기</a>
  </div>
</Modal>
