import { Controller } from '@hotwired/stimulus';

/*
 * Recherche SIREN/SIRET : interroge la route app_member_company_lookup et
 * pré-remplit la fiche d'identité de l'organisation.
 *
 * Amélioration progressive : la zone de recherche est rendue avec l'attribut
 * hidden, et c'est ce contrôleur qui l'affiche. Sans JavaScript, on ne voit
 * donc pas un bouton qui ne ferait rien ; les champs restent saisissables.
 *
 * Les messages viennent du serveur (clés error, origin, warnings). Seuls les
 * cas où le serveur n'a pas pu répondre en JSON ont un texte écrit ici.
 */

const SESSION_EXPIRED = 'Votre session a expiré. Reconnectez-vous, puis relancez la recherche.';
const UNEXPECTED = 'La recherche a échoué. Réessayez, ou remplissez les champs vous-même.';
const NETWORK_ERROR = 'Le serveur ne répond pas. Vérifiez votre connexion, puis réessayez.';

export default class extends Controller {
    static targets = ['searchZone', 'query', 'button', 'status'];
    static values = {
        url: String,
        // Préfixe des id des champs du formulaire : « organization_ ».
        fieldPrefix: String,
    };

    connect() {
        this.searchZoneTarget.hidden = false;
    }

    async search() {
        if (this.busy) {
            return;
        }

        this.setBusy(true);
        try {
            const result = await this.lookup(this.queryTarget.value);

            if (result.identity) {
                this.fill(result.identity);
                this.render([
                    { text: result.origin, className: 'text-success' },
                    ...(result.warnings ?? []).map((text) => ({ text, className: 'text-warning-emphasis' })),
                ]);
            } else {
                this.render([{ text: result.error, className: 'text-danger' }]);
            }
        } finally {
            this.setBusy(false);
        }
    }

    /**
     * Toujours un objet : la réponse JSON du serveur (200 : identity, origin,
     * warnings ; 404, 422, 503 : error), ou un { error } écrit ici quand le
     * serveur n'a pas pu répondre en JSON.
     */
    async lookup(query) {
        const url = new URL(this.urlValue, window.location.origin);
        url.searchParams.set('q', query);

        let response;
        try {
            response = await fetch(url, { headers: { Accept: 'application/json' } });
        } catch {
            return { error: NETWORK_ERROR };
        }

        // Session expirée : le pare-feu répond par une redirection vers
        // /login, que fetch suit sans rien dire. On reçoit alors la page de
        // connexion, en HTML.
        if (response.redirected) {
            return { error: SESSION_EXPIRED };
        }

        if (!(response.headers.get('Content-Type') ?? '').includes('application/json')) {
            return { error: UNEXPECTED };
        }

        try {
            const data = await response.json();

            return response.ok && data.identity ? data : { error: data.error ?? UNEXPECTED };
        } catch {
            return { error: UNEXPECTED };
        }
    }

    /**
     * Les clés de identity portent le nom des propriétés d'Organization, d'où
     * l'id du champ : organization_<propriété>. Une valeur absente (null)
     * vide le champ : elle appartenait peut-être à une autre structure.
     */
    fill(identity) {
        for (const [property, value] of Object.entries(identity)) {
            const field = this.field(property);
            if (!field) {
                continue;
            }

            // Le nom n'est rempli que s'il est vide : on n'écrase pas celui
            // que l'organisation s'est choisi.
            if ('name' === property && '' !== field.value.trim()) {
                continue;
            }

            field.value = value ?? '';
        }
    }

    /**
     * Branché sur l'événement input de toute la fiche (il remonte depuis
     * chaque champ). Un SIREN modifié à la main ne désigne plus la structure
     * trouvée : sa catégorie juridique, invisible, ne doit pas rester.
     * Le remplissage par fill() ne déclenche pas d'événement input.
     */
    identityEdited(event) {
        if (event.target !== this.field('siren')) {
            return;
        }

        const category = this.field('legalCategoryCode');
        if (category) {
            category.value = '';
        }
    }

    field(property) {
        return document.getElementById(this.fieldPrefixValue + property);
    }

    setBusy(busy) {
        this.busy = busy;
        this.buttonTarget.disabled = busy;
        this.statusTarget.setAttribute('aria-busy', String(busy));

        if (busy) {
            this.render([{ text: 'Recherche en cours…', className: 'text-body-secondary' }]);
        }
    }

    render(lines) {
        this.statusTarget.replaceChildren(...lines.map(({ text, className }) => {
            const line = document.createElement('p');
            line.className = `small mb-1 ${className}`;
            // textContent, jamais innerHTML : le texte contient des données
            // venues d'une API externe (nom, adresse…).
            line.textContent = text;

            return line;
        }));
    }
}
