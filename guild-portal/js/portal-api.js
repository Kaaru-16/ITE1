const portalApi = new URL('../api/portal-data.php', import.meta.url);

export async function request(action, data) {
    const options = data === undefined ? {} : {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content
        },
        body: JSON.stringify(data)
    };
    let response;
    try {
        const url = new URL(portalApi);
        url.searchParams.set('action', action);
        response = await fetch(url, options);
        return { ...await response.json(), httpStatus: response.status };
    } catch {
        return { error: 'The portal could not connect. Try again.', httpStatus: response?.status };
    }
}

export const post = (action, data = {}) => request(action, data);
