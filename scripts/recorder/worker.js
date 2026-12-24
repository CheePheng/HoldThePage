// Answers like any chat completions and image API, with models from Workers AI behind it. Stops at MAX_NEURONS, so a mistake
// in a loop can't use up the account's free daily allowance (10,000 neurons, shared with everything else on the account).
const WRITERS = {
  "gemma-4-26b": { id: "@cf/google/gemma-4-26b-a4b-it", input: 9091, output: 27273, extra: { chat_template_kwargs: { enable_thinking: false } } },
};
const PAINTERS = {
  "flux-1-schnell": { id: "@cf/black-forest-labs/flux-1-schnell", neurons: 57.6 },
  "flux-2-klein-4b": { id: "@cf/black-forest-labs/flux-2-klein-4b", neurons: 104.2, form: true },
};
let spent = 0;

export default {
  async fetch(request, env) {
    const { pathname } = new URL(request.url);
    if (pathname === "/spent") return Response.json({ neurons: Math.round(spent), limit: env.MAX_NEURONS });
    if (spent >= env.MAX_NEURONS) return Response.json({ error: "the recorder's own limit is reached" }, { status: 402 });
    const { model, ...body } = await request.json();
    try {
      return pathname.endsWith("/images/generations") ? await paint(env, model, body) : await write(env, model, body);
    } catch (error) {
      return Response.json({ error: String(error) }, { status: 503 });
    }
  },
};

async function write(env, model, body) {
  const chosen = WRITERS[model];
  if (!chosen) return Response.json({ error: `unknown model ${model}` }, { status: 400 });
  const result = await env.AI.run(chosen.id, { ...body, ...chosen.extra });
  const content = result.choices?.[0]?.message?.content ?? result.response;
  const usage = result.usage ?? {};
  spent += ((usage.prompt_tokens ?? 0) * chosen.input + (usage.completion_tokens ?? 0) * chosen.output) / 1e6;
  return Response.json({ model: "Gemma 4 26B", choices: [{ message: { role: "assistant", content } }], usage });
}

async function paint(env, model, { prompt, seed }) {
  const chosen = PAINTERS[model];
  if (!chosen) return Response.json({ error: `unknown model ${model}` }, { status: 400 });
  spent += chosen.neurons;
  let result;
  if (chosen.form) {
    const form = new FormData();
    form.append("prompt", prompt);
    form.append("width", "1024");
    form.append("height", "1024");
    if (seed !== undefined) form.append("seed", String(seed));
    const packed = new Response(form);
    result = await env.AI.run(chosen.id, { multipart: { body: packed.body, contentType: packed.headers.get("content-type") } });
  } else {
    result = await env.AI.run(chosen.id, { prompt, steps: 4 });
  }
  return Response.json({ created: Math.floor(Date.now() / 1000), data: [{ b64_json: result.image }] });
}
