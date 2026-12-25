import { bootstrapApplication } from '@angular/platform-browser';
import { App } from './app/app';
import { appConfig } from './app/app.config';

// The router keeps its addresses behind the "#" and forgets what stands before it, such as "?thumb".
if (location.search !== '' && location.hash === '') history.replaceState(null, '', `#/${location.search}`);

bootstrapApplication(App, appConfig).catch((error: unknown) => console.error(error));
