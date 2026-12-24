// Answers like any chat completions API, with models from Workers AI behind it. Stops at MAX_NEURONS, so a mistake in a loop
// can't use up the account's free daily allowance (10,000 neurons, shared with everything else on the account).
const MODELS = {
  "gemma-4-26b": { id: "@cf/google/gemma-4-26b-a4b-it", input: 9091, output: 27273, extra: { chat_template_kwargs: { enable_thinking: false } } },
};
let spent = 0;

export default {
  async fetch(request, env) {
    if (new URL(request.url).pathname === "/spent") return Response.json({ neurons: Math.round(spent), limit: env.MAX_NEURONS });
    const { model, ...body } = await request.json();
    const chosen = MODELS[model];
    if (!chosen) return Response.json({ error: `unknown model ${model}` }, { status: 400 });
    if (spent >= env.MAX_NEURONS) return Response.json({ error: "the recorder's own limit is reached" }, { status: 402 });
    try {
      const result = await env.AI.run(chosen.id, { ...body, ...chosen.extra });
      const content = result.choices?.[0]?.message?.content ?? result.response;
      const usage = result.usage ?? {};
      spent += ((usage.prompt_tokens ?? 0) * chosen.input + (usage.completion_tokens ?? 0) * chosen.output) / 1e6;
      return Response.json({ model: "Gemma 4 26B", choices: [{ message: { role: "assistant", content } }], usage });
    } catch (error) {
      return Response.json({ error: String(error) }, { status: 503 });
    }
  },
};
