<script>
  import { post } from '../lib/api.js';
  import { toast } from '../lib/state.svelte.js';
  import { fullDate } from '../lib/dates.js';

  // cycles: 지난 기록, current: 지금 읽는 중 { from, to, chapters } 또는 null
  let { cycles, current, onrestart } = $props();
  let busy = $state(false);
  const complete = $derived(current?.chapters >= 1189);
  const nextNth = $derived(cycles.filter((c) => c.nth).length + 1);

  async function restart() {
    const period = `${fullDate(current.from)} ~ ${fullDate(current.to)}`;
    const what = complete ? `${nextNth}독 완료` : `${current.chapters} / 1,189장 (완독 전)`;
    const warn = complete ? '' : '\n아직 다 읽지 않아 완독 횟수에는 넣지 않습니다.';
    if (!confirm(`지금까지 읽은 것을 기록하고 처음부터 다시 읽습니다.\n\n${period}\n${what}${warn}\n\n모든 읽음 표시가 비워지고, 진행 중인 통독의 진도도 0부터 시작합니다. 되돌릴 수 없습니다.`)) return;
    busy = true;
    try {
      await post('/cycle/restart', { chapters: current.chapters });
      toast('기록했습니다. 처음부터 다시 읽어요.');
      await onrestart();
    } catch (e) {
      toast(e.message);
    } finally {
      busy = false;
    }
  }
</script>

<section class="card pad cycles" aria-labelledby="cycles-title">
  <h2 id="cycles-title">통독 기록</h2>
  {#if current}
    {#if complete}<p class="msg">성경 전체를 다 읽었어요. 기록을 남기고 다시 시작할 수 있습니다.</p>{/if}
    <div class="cycle now">
      <b>읽는 중</b>
      <span>{fullDate(current.from)}부터 · {current.chapters.toLocaleString()} / 1,189장</span>
    </div>
  {:else}
    <p class="muted small">아직 읽은 장이 없습니다.</p>
  {/if}
  {#each cycles as c (c.id)}
    <div class="cycle">
      <b>{c.nth ? `${c.nth}독` : '중간 기록'}</b>
      <span>{fullDate(c.from)} ~ {fullDate(c.to)}{c.nth ? '' : ` · ${c.chapters.toLocaleString()}장`}</span>
      {#if c.plans}<small>{c.plans}</small>{/if}
    </div>
  {/each}
  {#if current}
    <button class="btn block gap" class:ghost={!complete} disabled={busy} onclick={restart}>처음부터 다시 읽기</button>
  {/if}
</section>
