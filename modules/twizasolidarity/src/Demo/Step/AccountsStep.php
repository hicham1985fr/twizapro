<?php
/**
 * TWIZA-DEMO-2026 · step 2 — one sign-in per demo cooperative.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A COOPERATIVE USER IS A PRESTASHOP CUSTOMER. THERE IS NO SECOND       │
 * │  ACCOUNT SYSTEM, AND THE PORTAL HAS NO PASSWORD OF ITS OWN.            │
 * │                                                                        │
 * │  So this step does two different things, in two different systems:     │
 * │  it creates a customer with PrestaShop's own API, and then asks        │
 * │  `CooperativeMembershipService::grant()` for the membership. The       │
 * │  second is the module's decision and is never written directly — it    │
 * │  checks the cooperative is eligible, that the customer can sign in,    │
 * │  and that nobody is being given a second live membership.              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * NO PASSWORD IS SET HERE, AND THAT IS DELIBERATE. A seeder that invents a
 * password has to put it somewhere, and everywhere it could put it is worse
 * than not having it: a constant in the repository, a line in a report, a
 * row in a log. The customer is created with a random one nobody records,
 * and `--credentials=DEMO-C01` mints a fresh one and prints it once, to the
 * terminal of the person who asked.
 *
 * NOTHING IS SENT. `Customer::add()` does not mail; the storefront's
 * registration controller does, and this is not it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Demo\Step;

use Twiza\Solidarity\Application\Access\CooperativeMembershipService;
use Twiza\Solidarity\Demo\DemoSeedGuard;
use Twiza\Solidarity\Demo\DemoStep;
use Twiza\Solidarity\Domain\Access\CooperativeRole;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeRepository;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeUserRepository;

final class AccountsStep implements DemoStep
{
    /** The employee the grants are recorded against. */
    private const EMPLOYEE = 1;

    /** @var CooperativeRepository */
    private $cooperatives;

    /** @var CooperativeUserRepository */
    private $users;

    /** @var CooperativeMembershipService */
    private $memberships;

    /** Why the last customer write failed, so the report can say. */
    private $lastError = '';

    public function __construct(
        ?CooperativeRepository $cooperatives = null,
        ?CooperativeUserRepository $users = null,
        ?CooperativeMembershipService $memberships = null
    ) {
        $this->cooperatives = $cooperatives ?? new CooperativeRepository();
        $this->users = $users ?? new CooperativeUserRepository();
        $this->memberships = $memberships ?? new CooperativeMembershipService();
    }

    public function key(): string
    {
        return 'accounts';
    }

    public function title(): string
    {
        return 'One sign-in per demo cooperative, granted through the service';
    }

    /**
     * The three logins, one per cooperative.
     *
     * The address is `@twiza.invalid` on purpose: `.invalid` is reserved by
     * RFC 2606 and can never be delivered to, so a demo account cannot reach
     * a real inbox even if something one day tries.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            ['cooperative' => 'DEMO-C01', 'email' => 'demo-c01@twiza.invalid',
             'firstname' => 'Fatima', 'lastname' => 'Azilal Démo',
             'role' => CooperativeRole::OWNER],
            ['cooperative' => 'DEMO-C02', 'email' => 'demo-c02@twiza.invalid',
             'firstname' => 'Brahim', 'lastname' => 'Tafraout Démo',
             'role' => CooperativeRole::OWNER],
            ['cooperative' => 'DEMO-C03', 'email' => 'demo-c03@twiza.invalid',
             'firstname' => 'Khadija', 'lastname' => 'Chefchaouen Démo',
             'role' => CooperativeRole::OWNER],
            /* The four roles of the partner-roles step (1.49.0), one sign-in
               each, so each space can be opened as its partner sees it. */
            ['cooperative' => 'DEMO-C04', 'email' => 'demo-c04@twiza.invalid',
             'firstname' => 'Youssef', 'lastname' => 'Référenceur Démo',
             'role' => CooperativeRole::OWNER],
            ['cooperative' => 'DEMO-C05', 'email' => 'demo-c05@twiza.invalid',
             'firstname' => 'Salma', 'lastname' => 'Exposante Démo',
             'role' => CooperativeRole::OWNER],
            ['cooperative' => 'DEMO-C06', 'email' => 'demo-c06@twiza.invalid',
             'firstname' => 'Hamza', 'lastname' => 'Exploitant Démo',
             'role' => CooperativeRole::OWNER],
            ['cooperative' => 'DEMO-C07', 'email' => 'demo-c07@twiza.invalid',
             'firstname' => 'Nadia', 'lastname' => 'Agrégatrice Démo',
             'role' => CooperativeRole::OWNER],
            ['cooperative' => 'DEMO-C08', 'email' => 'demo-c08@twiza.invalid',
             'firstname' => 'Omar', 'lastname' => 'Revendeur Démo',
             'role' => CooperativeRole::OWNER],
            /* 2026-10-01 — the two kinds that had no sign-in. */
            ['cooperative' => 'DEMO-C09', 'email' => 'demo-c09@twiza.invalid',
             'firstname' => 'Rachid', 'lastname' => 'Partenaire Démo',
             'role' => CooperativeRole::OWNER],
            ['cooperative' => 'DEMO-C10', 'email' => 'demo-c10@twiza.invalid',
             'firstname' => 'Zineb', 'lastname' => 'Association Démo',
             'role' => CooperativeRole::OWNER],
            /* 2026-09-30 (ADR-303) — a second person, NOT an owner, on two
               partners: the team section lists two names, and what an
               owner alone may do (the bank details, the statements) can be
               tried from the other side. `key` names the sign-in for
               --credentials, since the partner code is shared. */
            ['key' => 'DEMO-C01-B', 'cooperative' => 'DEMO-C01', 'email' => 'demo-c01-equipe@twiza.invalid',
             'firstname' => 'Aicha', 'lastname' => 'Equipe Azilal Démo',
             'role' => CooperativeRole::OPERATOR],
            ['key' => 'DEMO-C05-B', 'cooperative' => 'DEMO-C05', 'email' => 'demo-c05-equipe@twiza.invalid',
             'firstname' => 'Karim', 'lastname' => 'Equipe Galerie Démo',
             'role' => CooperativeRole::OPERATOR],
        ];
    }

    public function existing(): array
    {
        $customers = [];
        $memberships = [];
        $blocked = [];

        foreach (self::definitions() as $definition) {
            $idCustomer = $this->customerIdFor((string) $definition['email']);

            if ($idCustomer > 0) {
                $customers[$definition['key'] ?? $definition['cooperative']] = $idCustomer;
            }

            $idCooperative = $this->cooperativeIdFor((string) $definition['cooperative']);

            if ($idCooperative < 1) {
                /* Step 1 has not run. Said out loud rather than skipped: a
                   step that silently does nothing because its prerequisite
                   is missing is indistinguishable from one that is done. */
                $blocked[] = $definition['cooperative'] . ' has no cooperative yet';

                continue;
            }

            if ($idCustomer > 0 && $this->hasLiveMembership($idCustomer, $idCooperative)) {
                $memberships[$definition['key'] ?? $definition['cooperative']] = $idCustomer;
            }
        }

        return [
            'customers' => $customers,
            'memberships' => $memberships,
            'blocked' => $blocked,
        ];
    }

    public function plan(): array
    {
        $state = $this->existing();
        $plan = [];

        foreach (self::definitions() as $definition) {
            $code = (string) ($definition['key'] ?? $definition['cooperative']);

            if (!isset($state['customers'][$code])) {
                $plan[] = $code . ' — create the sign-in ' . $definition['email'];
            }

            if (!isset($state['memberships'][$code])
                && !in_array($definition['cooperative'] . ' has no cooperative yet', $state['blocked'], true)
            ) {
                $plan[] = $code . ' — grant the membership as ' . $definition['role'];
            }
        }

        return $plan;
    }

    public function apply(): array
    {
        $written = [];
        $refused = [];

        foreach (self::definitions() as $definition) {
            $code = (string) ($definition['key'] ?? $definition['cooperative']);
            $idCooperative = $this->cooperativeIdFor((string) $definition['cooperative']);

            if ($idCooperative < 1) {
                $refused[] = $code . ' — no cooperative; run the cooperatives step first';

                continue;
            }

            $idCustomer = $this->customerIdFor((string) $definition['email']);

            if ($idCustomer < 1) {
                $idCustomer = $this->createCustomer($definition);

                if ($idCustomer < 1) {
                    $refused[] = $code . ' — the sign-in could not be created'
                        . ($this->lastError === '' ? '' : ': ' . $this->lastError);

                    continue;
                }

                $written[] = $code . ' — sign-in created, customer ' . $idCustomer;
            }

            if ($this->hasLiveMembership($idCustomer, $idCooperative)) {
                continue;
            }

            /* THE MODULE'S DECISION, NOT THE SEEDER'S. `grant()` refuses a
               suspended cooperative, a customer who cannot sign in, and a
               second live membership — and a demo that wrote the row itself
               would be demonstrating a rule it had just walked around. */
            $result = $this->memberships->grant(
                $idCustomer, $idCooperative, (string) $definition['role'], self::EMPLOYEE,
                'TWIZA-DEMO-2026');

            if (empty($result['ok'])) {
                $refused[] = $code . ' — ' . (string) ($result['error'] ?? 'grant refused');

                continue;
            }

            $written[] = $code . ' — membership granted as ' . $definition['role'];
        }

        return ['written' => $written, 'refused' => $refused];
    }

    /**
     * Mint a fresh password for one demo account and hand it back ONCE.
     *
     * Not part of `apply()`. Seeding and handing out a credential are two
     * different acts, and only one of them should happen because somebody
     * typed `--apply`.
     *
     * @return array{ok: bool, message: string, password?: string, email?: string}
     */
    public function mintPassword(string $cooperativeCode): array
    {
        $definition = null;

        foreach (self::definitions() as $candidate) {
            if (($candidate['key'] ?? $candidate['cooperative']) === $cooperativeCode) {
                $definition = $candidate;

                break;
            }
        }

        if ($definition === null) {
            return ['ok' => false, 'message' => 'No demo account for ' . $cooperativeCode];
        }

        $idCustomer = $this->customerIdFor((string) $definition['email']);

        if ($idCustomer < 1) {
            return ['ok' => false, 'message' => 'That account has not been created yet'];
        }

        $customer = new \Customer($idCustomer);
        $password = self::randomPassword();
        $customer->passwd = \Tools::hash($password);

        if (!$customer->update()) {
            return ['ok' => false, 'message' => 'The password could not be set'];
        }

        return [
            'ok' => true,
            'message' => 'Shown once. It is not stored anywhere and not written to any report.',
            'email' => (string) $definition['email'],
            'password' => $password,
        ];
    }

    /* ═════════════════════════════ internals ═════════════════════════════ */

    private function cooperativeIdFor(string $code): int
    {
        foreach (array_merge(CooperativesStep::definitions(), PartnerRolesStep::definitions()) as $definition) {
            if ($definition['code'] !== $code) {
                continue;
            }

            return $this->cooperatives->idByExternalLink(
                DemoSeedGuard::TOKEN, $definition['external_id']);
        }

        return 0;
    }

    private function customerIdFor(string $email): int
    {
        $id = \Db::getInstance()->getValue(
            'SELECT `id_customer` FROM `' . _DB_PREFIX_ . 'customer`
              WHERE `email` = \'' . pSQL($email) . '\' AND `deleted` = 0');

        return (int) $id;
    }

    private function hasLiveMembership(int $idCustomer, int $idCooperative): bool
    {
        foreach ($this->users->membershipsForCustomer($idCustomer) as $membership) {
            if ((int) $membership['id_ts_cooperative'] !== $idCooperative) {
                continue;
            }

            if ((int) $membership['active'] === 1 && $membership['revoked_at'] === null) {
                return true;
            }
        }

        return false;
    }

    /**
     * A PrestaShop customer, marked, and refused rather than fatal.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  `Customer::add()` THROWS. IT DOES NOT RETURN FALSE.             │
     * │                                                                  │
     * │  « Azilal (démo) » is not a name as far as `Validate::isName()`  │
     * │  is concerned — parentheses are not in the pattern — and the      │
     * │  first run of this step died on the FIRST definition with an     │
     * │  uncaught PrestaShopException, having written nothing and having │
     * │  said nothing about the other two. One malformed definition must │
     * │  cost one account, not the run.                                  │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * `company` carries the mark. It is a real customer field, it is shown
     * on the customer screen, and it means a demo sign-in can be told from
     * the 2 013 real ones without knowing this file exists.
     *
     * @param array<string, mixed> $definition
     */
    private function createCustomer(array $definition): int
    {
        try {
            $customer = new \Customer();
            $customer->firstname = (string) $definition['firstname'];
            $customer->lastname = (string) $definition['lastname'];
            $customer->email = (string) $definition['email'];
            $customer->company = DemoSeedGuard::TOKEN;
            $customer->passwd = \Tools::hash(self::randomPassword());
            $customer->active = 1;
            $customer->id_lang = 3;
            /* Both off, and not because a demo is tidy: this shop's
               notifiers read these, and the standing rule is that nothing
               leaves this environment. */
            $customer->newsletter = 0;
            $customer->optin = 0;

            return $customer->add() ? (int) $customer->id : 0;
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();

            return 0;
        }
    }

    /**
     * A password nobody has seen, including this process after it returns.
     *
     * `random_bytes` rather than `rand`: a demo credential is still a
     * credential, and one that is guessable from a timestamp is a door.
     */
    private static function randomPassword(): string
    {
        return 'Dm' . rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'Aa'), '=') . '!7';
    }
}
