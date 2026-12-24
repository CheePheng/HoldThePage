/**
 * Lets one PHP process run at a time, from one answer to its next question.
 *
 * All processes share one SQLite file, and PHP-WASM in a browser grants every file lock that is asked for. A process can also
 * pause for a moment in the middle of a transaction. Without this, a second one would read the half-finished work of the
 * first: three workers once took the same page with the same ticket. On a server the database's own locks do this job.
 */
export class Turn {
  private taken = false;
  private readonly requests: (() => void)[] = [];
  private readonly workers: (() => void)[] = [];
  private readonly channel = new MessageChannel();

  constructor() {
    this.channel.port1.onmessage = () => {
      // Web requests go first: a person is waiting for them.
      const next = this.requests.shift() ?? this.workers.shift();
      if (next === undefined) this.taken = false;
      else next();
    };
  }

  async take(who: "request" | "worker"): Promise<void> {
    if (!this.taken) {
      this.taken = true;
      return;
    }
    await new Promise<void>((resolve) => (who === "request" ? this.requests : this.workers).push(resolve));
  }

  /** The next one starts after a trip through the event loop, so that messages from the page get in between two workers. */
  give(): void {
    this.channel.port2.postMessage(null);
  }
}
