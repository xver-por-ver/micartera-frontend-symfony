<?php

declare(strict_types=1);

namespace Xver\MiCartera\Frontend\Symfony\Stock\Interface\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;
use Xver\MiCartera\Domain\Stock\Application\Command\Dividend\CashDividendCreateCommand;
use Xver\MiCartera\Domain\Stock\Application\Command\Dividend\CashDividendDeleteCommand;
use Xver\MiCartera\Domain\Stock\Application\Command\Dividend\CashDividendUpdateCommand;
use Xver\MiCartera\Domain\Stock\Domain\Dividend\CashDividendAmountException;
use Xver\MiCartera\Domain\Stock\Domain\Dividend\CashDividendPersistenceInterface;
use Xver\MiCartera\Domain\Account\Domain\AccountPersistenceInterface;
use Xver\MiCartera\Domain\Number\Domain\Number;
use Xver\MiCartera\Domain\Stock\Domain\StockPersistenceInterface;
use Xver\MiCartera\Domain\Stock\Domain\Transaction\AcquisitionPersistenceInterface;
use Xver\MiCartera\Domain\Stock\Domain\Transaction\LiquidationPersistenceInterface;
use Xver\MiCartera\Frontend\Symfony\Shared\Infrastructure\Http\Redirect;
use Xver\MiCartera\Frontend\Symfony\Stock\Interface\Form\CashDividendType;
use Xver\MiCartera\Frontend\Symfony\Stock\Interface\Form\NumericStringData;
use Xver\PhpAppCoreBundle\Entity\Domain\EntityNotFoundException;
use Xver\PhpAppCoreBundle\Exception\Domain\DomainExceptionTranslator;
use Xver\PhpAppCoreBundle\Exception\Domain\DomainViolationException;

#[Route('/{_locale<%app.locales%>}/cashdividend', name: 'cashdividend_')]
final class CashDividendController extends AbstractController
{
    #[Route('/new/{stock}', name: 'new', methods: ['GET', 'POST'])]
    public function create(
        string $stock,
        Request $request,
        TranslatorInterface $translator,
        DomainExceptionTranslator $exceptionTranslator,
        CashDividendPersistenceInterface $cashDividendPersistence,
        AcquisitionPersistenceInterface $acquisitionPersistence,
        LiquidationPersistenceInterface $liquidationPersistence,
        AccountPersistenceInterface $accountPersistence,
        StockPersistenceInterface $stockPersistence,
        NumericStringData $numericStringData,
        Redirect $redirect,
        RouterInterface $router
    ): Response {
        $form = $this->createForm(CashDividendType::class, [
            'refererPage' => $request->headers->get('referer', ''),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                /** @psalm-suppress PossiblyNullReference */
                $identifier = $this->getUser()->getUserIdentifier();
                /** @var \DateTime $dateTime */
                $dateTime = $form->get('datetime')->getData();
                new CashDividendCreateCommand(
                    $cashDividendPersistence,
                    $acquisitionPersistence,
                    $liquidationPersistence,
                    $accountPersistence,
                    $stockPersistence
                )->invoke(
                    $stock,
                    $dateTime,
                    new Number($numericStringData->from($form, 'dividendPerShare')),
                    $identifier,
                    new Number($numericStringData->from($form, 'expenses'))
                );
                $this->addFlash('success', $translator->trans('actionCompletedSuccessfully'));

                return $redirect->redirectLocal(
                    $router,
                    (string) $form->get('refererPage')->getData(),
                    'stockportfolio_index'
                );
            } catch (CashDividendAmountException $exception) {
                $this->addFlash('error', $exception->getTranslatableMessage()->trans($translator));
            } catch (DomainViolationException $exception) {
                $this->addFlash('error', $exceptionTranslator->getTranslatedException($exception, $translator)->getMessage());
            }
        }

        return $this->render('stock/dividend/form.html.twig', ['form' => $form, 'stockCode' => $stock]);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(
        string $id,
        Request $request,
        TranslatorInterface $translator,
        CashDividendPersistenceInterface $cashDividendPersistence,
        Redirect $redirect,
        RouterInterface $router
    ): Response {
        if (!Uuid::isValid($id)) {
            throw $this->createNotFoundException();
        }
        try {
            $cashDividend = $cashDividendPersistence->getRepository()->findByIdOrThrowException(new Uuid($id));
        } catch (EntityNotFoundException) {
            throw $this->createNotFoundException();
        }
        /** @psalm-suppress PossiblyNullReference */
        if ($cashDividend->getAccount()->getIdentifier() !== $this->getUser()->getUserIdentifier()) {
            throw $this->createNotFoundException();
        }

        if (!$this->isCsrfTokenValid('delete' . $id, (string) $request->request->get('_token'))) {
            $this->addFlash('error', $translator->trans('invalidFormToken'));
        } else {
            new CashDividendDeleteCommand($cashDividendPersistence)->invoke($id);
            $this->addFlash('success', $translator->trans('actionCompletedSuccessfully'));
        }

        return $redirect->redirectLocal(
            $router,
            (string) $request->request->get('returnTo', ''),
            'stock_update',
            ['id' => $cashDividend->getStock()->getId()]
        );
    }

    #[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(
        string $id,
        Request $request,
        TranslatorInterface $translator,
        DomainExceptionTranslator $exceptionTranslator,
        CashDividendPersistenceInterface $cashDividendPersistence,
        NumericStringData $numericStringData,
        Redirect $redirect,
        RouterInterface $router
    ): Response {
        if (!Uuid::isValid($id)) {
            throw $this->createNotFoundException();
        }
        $cashDividend = $cashDividendPersistence->getRepository()->findByIdOrThrowException(new Uuid($id));
        /** @psalm-suppress PossiblyNullReference */
        if ($cashDividend->getAccount()->getIdentifier() !== $this->getUser()->getUserIdentifier()) {
            throw $this->createNotFoundException();
        }

        $form = $this->createForm(CashDividendType::class, [
            'dividendPerShare' => $cashDividend->getDividendPerShare()->getValue(),
            'expenses' => $cashDividend->getExpenses()->getValue(),
            'refererPage' => $request->headers->get('referer', ''),
        ], [
            'include_datetime' => false,
            'submit_label' => 'update',
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                new CashDividendUpdateCommand($cashDividendPersistence)->invoke(
                    $id,
                    new Number($numericStringData->from($form, 'dividendPerShare')),
                    new Number($numericStringData->from($form, 'expenses'))
                );
                $this->addFlash('success', $translator->trans('actionCompletedSuccessfully'));

                return $redirect->redirectLocal(
                    $router,
                    (string) $form->get('refererPage')->getData(),
                    'stock_update',
                    ['id' => $cashDividend->getStock()->getId()]
                );
            } catch (DomainViolationException $exception) {
                $this->addFlash('error', $exceptionTranslator->getTranslatedException($exception, $translator)->getMessage());
            }
        }

        return $this->render('stock/dividend/form.html.twig', [
            'form' => $form,
            'stockCode' => $cashDividend->getStock()->getId(),
            'edit' => true,
            'recordedDate' => $cashDividend->getDateTimeUtc(),
        ]);
    }
}
