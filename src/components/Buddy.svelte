<script>
  import { app } from '../lib/state.svelte.js';
  let { mood = 'point', size = 120 } = $props();

  // 서버에 올린 캐릭터 그림이 있으면 그것을, 없으면 아래 기본 캐릭터(새싹)를 그린다
  const version = $derived(app.characters?.[mood]);
  let broken = $state('');
  const eyes = {
    point: 'M36 52h8M58 52h8', peek: 'M38 50a3 3 0 1 0 .1 0M62 50a3 3 0 1 0 .1 0M32 43l12-3', wait: 'M36 52h8M58 52h8',
    rocket: 'M35 54q5-8 10 0M57 54q5-8 10 0', crown: 'M35 52q5 5 10 0M57 52q5 5 10 0', love: 'M35 54q5-8 10 0M57 54q5-8 10 0',
    shock: 'M40 47a5 5 0 1 0 .1 0M62 47a5 5 0 1 0 .1 0', cry: 'M35 50l10 4M67 50l-10 4', wonder: 'M40 49a3 3 0 1 0 .1 0M62 49a3 3 0 1 0 .1 0',
  };
  const mouth = {
    point: 'M42 66q9 9 18 0', peek: 'M44 70h14', wait: 'M46 69h10', rocket: 'M40 64q11 18 22 0z', crown: 'M43 68q10 6 18-3',
    love: 'M41 65q10 13 20 0z', shock: 'M51 63a6 8 0 1 0 .1 0z', cry: 'M42 73q9-12 18 0', wonder: 'M45 71q6-5 12 0',
  };
  const extra = {
    crown: '<path d="M34 24l-3-16 12 8 8-12 8 12 12-8-3 16z" fill="#ffc933" stroke="#1d2b3a" stroke-width="2.5" stroke-linejoin="round"/>',
    love: '<path d="M12 36c-8-6-8-14-2-14 3 0 4 3 4 3s1-3 4-3c6 0 6 8-2 14l-2 2zM88 30c-6-5-6-11-1-11 2 0 3 2 3 2s1-2 3-2c5 0 5 6-1 11l-2 2z" fill="#e8486a"/>',
    shock: '<path d="M84 16v18M92 18v14M84 42v1M92 40v1" stroke="#dc3545" stroke-width="5" stroke-linecap="round"/>',
    cry: '<path d="M38 57c-2 10-8 16-3 18s8-6 3-18zM64 57c2 10 8 16 3 18s-8-6-3-18z" fill="#4aa8ff"/>',
    wonder: '<path d="M82 18q2-10 10-7t-2 11v6M90 36v1" fill="none" stroke="#ff9f1c" stroke-width="5" stroke-linecap="round"/>',
    wait: '<g fill="#1d2b3a"><circle cx="80" cy="30" r="3"/><circle cx="89" cy="30" r="3"/><circle cx="98" cy="30" r="3"/></g>',
    rocket: '<path d="M8 20l6 8M92 18l-6 9M18 8l3 10M80 6l-3 11" stroke="#e8486a" stroke-width="4" stroke-linecap="round"/>',
  };
</script>

{#if version && broken !== mood}
  <img class="buddy" src="api/index.php?r=/character&m={mood}&v={version}" width={size} alt="" onerror={() => (broken = mood)} />
{:else}
  <svg class="buddy plainbuddy" width={size} height={size} viewBox="0 0 102 102" aria-hidden="true">
    <path d="M51 28c26-6 40 14 38 35-2 23-18 34-38 34S15 86 13 63c-2-21 12-41 38-35z" fill="#8fd36b" stroke="#1d2b3a" stroke-width="3" />
    <path d="M51 28c0-8 2-12 5-15M55 16c6-8 17-7 21-3-5 8-15 10-21 3zM52 20c-5-7-15-7-19-2 5 7 13 8 19 2z" fill="#3fae52" stroke="#1d2b3a" stroke-width="2.5" stroke-linejoin="round" />
    <path d={eyes[mood] ?? eyes.point} fill="none" stroke="#1d2b3a" stroke-width="3.5" stroke-linecap="round" />
    <path d={mouth[mood] ?? mouth.point} fill={['rocket', 'love', 'shock'].includes(mood) ? '#8d2436' : 'none'} stroke="#1d2b3a" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" />
    {@html extra[mood] ?? ''}
  </svg>
{/if}
