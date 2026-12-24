import { HttpClient } from '@angular/common/http';
import { inject, Injectable, signal, type Signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';

/** The cats' pictures, each fetched once. */
@Injectable({ providedIn: 'root' })
export class Photos {
  private readonly http = inject(HttpClient);
  private readonly known = new Map<string, Signal<string | null>>();

  /** An address for <img>, null until the picture has arrived. */
  address(file: string): Signal<string | null> {
    let address = this.known.get(file);
    if (address === undefined) {
      const loading = signal<string | null>(null);
      address = loading;
      this.known.set(file, address);
      firstValueFrom(this.http.get(`/api/photos/${file}`, { responseType: 'blob' }))
        .then((picture) => loading.set(URL.createObjectURL(picture)))
        .catch(() => this.known.delete(file));
    }
    return address;
  }
}
