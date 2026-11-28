<script>
  import { app, prefs, savePrefs, toast, MAX_VERSIONS } from '../lib/state.svelte.js';

  const chosen = $derived(prefs().versions);

  function toggle(code) {
    if (chosen.includes(code)) {
      if (chosen.length === 1) return toast('번역 하나는 남겨 두어야 해요.');
      savePrefs({ versions: chosen.filter((c) => c !== code) });
    } else {
      if (chosen.length >= MAX_VERSIONS) return toast(`${MAX_VERSIONS}개까지 볼 수 있어요. 하나를 빼고 골라 주세요.`);
      savePrefs({ versions: [...chosen, code] });
    }
  }
</script>

<div class="seg versions" role="group" aria-label="성경 번역">
  {#each app.bible.versions as v (v.code)}
    {@const order = chosen.indexOf(v.code) + 1}
    <button class:on={order} aria-pressed={order > 0} onclick={() => toggle(v.code)}>
      <i aria-hidden="true">{order || ''}</i><span>{v.name}</span>{#if order}<span class="sr">, {order}번째</span>{/if}
    </button>
  {/each}
</div>
<p class="versions-hint">누른 순서대로 {MAX_VERSIONS}개까지 함께 볼 수 있어요.</p>
